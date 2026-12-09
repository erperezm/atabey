<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Manual entries of the books: balanced, only for the admin, undone by a mirror entry (ATB-16.4). */
class ManualEntriesTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $suffix = ''): string
    {
        return "/api/projects/{$this->project->id}/journal-entries{$suffix}";
    }

    private function account(string $code): Account
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Account::query()->where('code', $code)->firstOrFail());
    }

    /**
     * Salaries paid in cash: expense against cash.
     *
     * @return array<string, mixed>
     */
    private function salaries(string $amount = '25000.00'): array
    {
        $expenseAccount = app(CurrentProject::class)->runAs($this->project, fn () => Account::query()->where('code', 'like', '6%')->orderBy('code')->firstOrFail());

        return [
            'entry_date' => '2026-12-05', 'description' => 'December salaries',
            'lines' => [
                ['account_id' => $expenseAccount->id, 'debit' => $amount],
                ['account_id' => $this->account('1101')->id, 'credit' => $amount],
            ],
        ];
    }

    public function test_the_admin_posts_a_balanced_entry_and_sees_it_listed(): void
    {
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url(), $this->salaries())->assertCreated()
            ->assertJsonPath('description', 'December salaries')
            ->assertJsonPath('reversed', false)
            ->assertJsonCount(2, 'lines')
            ->assertJsonPath('lines.0.debit', '25000.00')
            ->assertJsonPath('lines.1.credit', '25000.00');

        $this->getJson($this->url())->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.entry_date', '2026-12-05');
    }

    public function test_each_entry_is_its_own_document(): void
    {
        $this->as(ProjectRole::Admin);
        $this->postJson($this->url(), $this->salaries())->assertCreated();
        $this->postJson($this->url(), $this->salaries('100.00'))->assertCreated();

        $this->getJson($this->url())->assertJsonCount(2, 'data');
        $ids = app(CurrentProject::class)->runAs($this->project, fn () => JournalEntry::query()->pluck('source_id')->sort()->values()->all());
        $this->assertSame([1, 2], $ids);
    }

    public function test_an_unbalanced_entry_or_a_bad_line_is_refused(): void
    {
        $this->as(ProjectRole::Admin);
        $payload = $this->salaries();

        $unbalanced = $payload;
        $unbalanced['lines'][1]['credit'] = '24999.00';
        $this->postJson($this->url(), $unbalanced)->assertUnprocessable()->assertJsonValidationErrors('lines');

        $both = $payload;
        $both['lines'][0]['credit'] = '5.00';
        $this->postJson($this->url(), $both)->assertUnprocessable()->assertJsonValidationErrors('lines.0.debit');

        $empty = $payload;
        $empty['lines'][0]['debit'] = '0';
        $this->postJson($this->url(), $empty)->assertUnprocessable();

        $oneLine = $payload;
        $oneLine['lines'] = [$payload['lines'][0]];
        $this->postJson($this->url(), $oneLine)->assertUnprocessable()->assertJsonValidationErrors('lines');

        $this->postJson($this->url(), ['description' => 'x'])->assertUnprocessable();
        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => JournalEntry::query()->count()));
    }

    public function test_a_switched_off_account_receives_nothing(): void
    {
        $this->as(ProjectRole::Admin);
        $payload = $this->salaries();
        app(CurrentProject::class)->runAs($this->project, fn () => Account::query()->whereKey($payload['lines'][1]['account_id'])->update(['active' => false]));

        $this->postJson($this->url(), $payload)->assertUnprocessable()->assertJsonValidationErrors('lines.1.account_id');
    }

    public function test_an_entry_is_undone_with_a_mirror_once(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->postJson($this->url(), $this->salaries())->json('id');

        $this->postJson($this->url("/{$id}/reverse"))->assertOk()->assertJsonPath('reversed', true);
        $this->postJson($this->url("/{$id}/reverse"))->assertOk()->assertJsonPath('reversed', true);

        // The original and one mirror; nothing was edited or deleted.
        $this->assertSame(2, app(CurrentProject::class)->runAs($this->project, fn () => JournalEntry::query()->count()));
        $this->getJson($this->url())->assertJsonCount(1, 'data');
    }

    public function test_only_manual_entries_can_be_undone_here(): void
    {
        $this->as(ProjectRole::Admin);
        $other = app(CurrentProject::class)->runAs($this->project, fn () => JournalEntry::query()->create([
            'entry_date' => '2026-12-01', 'source_type' => 'sale', 'source_id' => 9, 'description' => 'Sale',
        ]));

        $this->postJson($this->url("/{$other->id}/reverse"))->assertNotFound();
    }

    public function test_only_the_admin_keeps_the_books(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->postJson($this->url(), $this->salaries())->json('id');

        $this->as(ProjectRole::Operator);
        $this->getJson($this->url())->assertForbidden();
        $this->postJson($this->url(), [])->assertForbidden();
        $this->postJson($this->url("/{$id}/reverse"))->assertForbidden();
    }

    public function test_entries_of_another_project_are_not_visible(): void
    {
        $this->as(ProjectRole::Admin);
        $this->postJson($this->url(), $this->salaries())->assertCreated();
        $id = (int) JournalEntry::query()->withoutGlobalScopes()->value('id');

        $other = Project::factory()->create();
        app(Members::class)->add($other, User::query()->latest('id')->firstOrFail(), ProjectRole::Admin);
        $this->getJson("/api/projects/{$other->id}/journal-entries")->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/projects/{$other->id}/journal-entries/{$id}/reverse")->assertNotFound();
    }
}
