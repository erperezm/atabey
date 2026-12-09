<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** A closed month cannot be changed: nothing is posted or undone in it until it is reopened (ATB-16.6). */
class ClosedMonthsTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['itbis_rate' => '18', 'prices_include_itbis' => false]);
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $suffix): string
    {
        return "/api/projects/{$this->project->id}/{$suffix}";
    }

    /**
     * @return array<string, mixed>
     */
    private function manual(string $date): array
    {
        $account = fn (string $code) => app(CurrentProject::class)->runAs($this->project, fn () => Account::query()->where('code', $code)->firstOrFail()->id);

        return [
            'entry_date' => $date, 'description' => 'Salaries',
            'lines' => [['account_id' => $account('6101'), 'debit' => '100.00'], ['account_id' => $account('1101'), 'credit' => '100.00']],
        ];
    }

    public function test_the_admin_closes_a_finished_month_and_sees_it_listed_then_reopens_it(): void
    {
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url('accounting-periods'), ['month' => '2026-10'])->assertCreated()->assertJsonPath('month', '2026-10');
        $this->postJson($this->url('accounting-periods'), ['month' => '2026-09'])->assertCreated();
        $this->getJson($this->url('accounting-periods'))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.month', '2026-10');

        $this->deleteJson($this->url('accounting-periods/2026-10'))->assertNoContent();
        $this->getJson($this->url('accounting-periods'))->assertJsonCount(1, 'data');
        $this->deleteJson($this->url('accounting-periods/2026-10'))->assertNotFound();
    }

    public function test_only_a_month_that_has_ended_and_is_not_closed_yet_can_be_closed(): void
    {
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url('accounting-periods'), ['month' => now(config('app.timezone'))->format('Y-m')])->assertUnprocessable()->assertJsonValidationErrors('month');
        $this->postJson($this->url('accounting-periods'), ['month' => now(config('app.timezone'))->addMonth()->format('Y-m')])->assertUnprocessable();
        $this->postJson($this->url('accounting-periods'), ['month' => '2026-13'])->assertUnprocessable();
        $this->postJson($this->url('accounting-periods'), ['month' => 'soon'])->assertUnprocessable();

        $this->postJson($this->url('accounting-periods'), ['month' => '2026-10'])->assertCreated();
        $this->postJson($this->url('accounting-periods'), ['month' => '2026-10'])->assertUnprocessable();
    }

    public function test_nothing_can_be_posted_or_undone_in_a_closed_month(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->postJson($this->url('journal-entries'), $this->manual('2026-10-15'))->assertCreated()->json('id');
        $this->postJson($this->url('accounting-periods'), ['month' => '2026-10'])->assertCreated();

        $this->postJson($this->url('journal-entries'), $this->manual('2026-10-20'))->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->postJson($this->url("journal-entries/{$id}/reverse"))->assertUnprocessable()->assertJsonValidationErrors('period');
        // Other months stay open.
        $this->postJson($this->url('journal-entries'), $this->manual('2026-11-02'))->assertCreated();

        $this->assertSame(2, app(CurrentProject::class)->runAs($this->project, fn () => JournalEntry::query()->count()));
    }

    public function test_reopening_lets_the_month_change_again(): void
    {
        $this->as(ProjectRole::Admin);
        $this->postJson($this->url('accounting-periods'), ['month' => '2026-10'])->assertCreated();
        $this->postJson($this->url('journal-entries'), $this->manual('2026-10-20'))->assertUnprocessable();

        $this->deleteJson($this->url('accounting-periods/2026-10'))->assertNoContent();
        $this->postJson($this->url('journal-entries'), $this->manual('2026-10-20'))->assertCreated();
    }

    public function test_a_document_dated_in_a_closed_month_cannot_be_confirmed(): void
    {
        $this->as(ProjectRole::Admin);
        $general = $this->generalLocation($this->project);
        $product = $this->product($this->project);
        $supplier = app(CurrentProject::class)->runAs($this->project, fn (): Supplier => Supplier::query()->create([
            'document_type' => 'rnc', 'document_number' => '131234569', 'name' => 'Agro Import SRL', 'currency' => 'DOP', 'credit_days' => 30,
        ]));
        $this->postJson($this->url('accounting-periods'), ['month' => '2026-10'])->assertCreated();

        $id = $this->postJson($this->url('purchases'), [
            'purchase_date' => '2026-10-05', 'supplier_id' => $supplier->id, 'kind' => 'container', 'payment_terms' => 'cash', 'currency' => 'DOP',
            'lines' => [['product_id' => $product->id, 'quantity' => '20', 'unit_cost' => '150.0000', 'batch_number' => 'L-1', 'expiry_date' => '2027-12-01', 'location_id' => $general->id]],
        ])->assertCreated()->json('id');

        $this->postJson($this->url("purchases/{$id}/confirm"))->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->getJson($this->url("purchases/{$id}"))->assertJsonPath('status', 'draft');
        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => JournalEntry::query()->count()));
    }

    public function test_only_the_admin_closes_months_and_each_project_has_its_own(): void
    {
        $this->as(ProjectRole::Admin);
        $this->postJson($this->url('accounting-periods'), ['month' => '2026-10'])->assertCreated();
        $other = Project::factory()->create();
        app(Members::class)->add($other, User::query()->latest('id')->firstOrFail(), ProjectRole::Admin);
        $this->getJson("/api/projects/{$other->id}/accounting-periods")->assertOk()->assertJsonCount(0, 'data');

        $this->as(ProjectRole::Operator);
        $this->getJson($this->url('accounting-periods'))->assertForbidden();
        $this->postJson($this->url('accounting-periods'), ['month' => '2026-09'])->assertForbidden();
        $this->deleteJson($this->url('accounting-periods/2026-10'))->assertForbidden();
    }
}
