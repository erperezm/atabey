<?php

namespace Tests\Feature\Accounting;

use App\Accounting\AccountRole;
use App\Accounting\MappedAccounts;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Which account does each job of the books: defaults, rules, protection, isolation (ATB-16.2). */
class AccountMappingTest extends TestCase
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
        return "/api/projects/{$this->project->id}/account-mappings{$suffix}";
    }

    private function account(string $code, ?Project $project = null): Account
    {
        return app(CurrentProject::class)->runAs($project ?? $this->project, fn () => Account::query()->where('code', $code)->firstOrFail());
    }

    public function test_every_job_starts_on_its_account_of_the_standard_chart(): void
    {
        $rows = $this->as(ProjectRole::Admin)->getJson($this->url())->assertOk()->json();

        $this->assertCount(count(AccountRole::cases()), $rows);
        foreach ($rows as $row) {
            $role = AccountRole::from($row['role']);
            $this->assertSame($this->account($role->defaultCode())->id, $row['account_id'], $row['role']);
            $this->assertSame($role->type()->value, $row['type']);
        }
    }

    public function test_every_default_code_exists_in_the_standard_chart_with_the_type_of_its_role(): void
    {
        foreach (AccountRole::cases() as $role) {
            $this->assertSame($role->type(), $this->account($role->defaultCode())->type, $role->value);
        }
    }

    public function test_posting_asks_for_the_account_by_role(): void
    {
        $this->assertSame('1301', app(CurrentProject::class)->runAs($this->project, fn () => app(MappedAccounts::class)->for(AccountRole::Inventory)->code));
    }

    public function test_defaults_only_fill_the_jobs_with_no_mapping(): void
    {
        $other = $this->account('1102');
        $this->as(ProjectRole::Admin)->putJson($this->url('/cash'), ['account_id' => $other->id])->assertOk();

        app(MappedAccounts::class)->ensureDefaultsFor($this->project);

        $this->assertSame($other->id, app(CurrentProject::class)->runAs($this->project, fn () => AccountMapping::query()->where('role', 'cash')->value('account_id')));
        $this->assertSame(count(AccountRole::cases()), app(CurrentProject::class)->runAs($this->project, fn () => AccountMapping::query()->count()));
    }

    public function test_the_admin_points_a_job_at_another_account_of_the_same_type(): void
    {
        $this->as(ProjectRole::Admin);
        $bank = $this->postJson("/api/projects/{$this->project->id}/accounts", ['code' => '110301', 'name' => 'Banco Popular', 'parent_id' => $this->account('1103')->id])->json('id');

        $this->putJson($this->url('/bank'), ['account_id' => $bank])->assertOk()->assertJsonPath('account_id', $bank);
        $this->assertSame('110301', app(CurrentProject::class)->runAs($this->project, fn () => app(MappedAccounts::class)->for(AccountRole::Bank)->code));
    }

    public function test_a_job_needs_an_active_account_of_its_type(): void
    {
        $rent = $this->account('6110');
        $this->as(ProjectRole::Admin);

        $this->putJson($this->url('/bank'), ['account_id' => $this->account('4101')->id])->assertStatus(422);
        $this->patchJson("/api/projects/{$this->project->id}/accounts/{$rent->id}", ['name' => 'Alquiler', 'active' => false])->assertOk();
        $this->putJson($this->url('/general_expense'), ['account_id' => $rent->id])->assertStatus(422)
            ->assertJsonPath('message', 'A switched-off account cannot be used. Switch it on first.');
    }

    public function test_an_account_that_does_a_job_is_neither_switched_off_nor_deleted(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->postJson("/api/projects/{$this->project->id}/accounts", ['code' => '6120', 'name' => 'Gastos varios'])->json('id');
        $this->putJson($this->url('/general_expense'), ['account_id' => $id])->assertOk();

        $this->patchJson("/api/projects/{$this->project->id}/accounts/{$id}", ['name' => 'X', 'active' => false])->assertStatus(409);
        $this->deleteJson("/api/projects/{$this->project->id}/accounts/{$id}")->assertStatus(409)
            ->assertJsonPath('message', 'This account does a job in the books (see the mapping or the expense categories). Point that job at another account first.');

        $this->putJson($this->url('/general_expense'), ['account_id' => $this->account('6113')->id])->assertOk();
        $this->deleteJson("/api/projects/{$this->project->id}/accounts/{$id}")->assertNoContent();
    }

    public function test_an_unknown_job_and_an_account_of_another_project_are_refused(): void
    {
        $foreign = $this->account('1101', Project::factory()->create());
        $this->as(ProjectRole::Admin);

        $this->putJson($this->url('/nonsense'), ['account_id' => $this->account('1101')->id])->assertNotFound();
        $this->putJson($this->url('/cash'), ['account_id' => $foreign->id])->assertJsonValidationErrors('account_id');
    }

    public function test_only_the_admin_reads_or_changes_the_mapping(): void
    {
        $cash = $this->account('1101');

        $this->as(ProjectRole::Operator)->getJson($this->url())->assertForbidden();
        $this->as(ProjectRole::Operator)->putJson($this->url('/cash'), ['account_id' => $cash->id])->assertForbidden();
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/account-mappings');
        $this->assertProjectIsolated('PUT', '/api/projects/{project}/account-mappings/cash', ['account_id' => 1]);
    }
}
