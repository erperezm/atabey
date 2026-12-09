<?php

namespace Tests\Feature\Expenses;

use App\Expenses\ExpenseStatus;
use App\Expenses\RecurringExpenses;
use App\Models\DailyRate;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Project;
use App\Models\RecurringExpense;
use App\Models\Supplier;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Illuminate\Support\Carbon;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Monthly expenses that become drafts by themselves (ATB-5.9). */
class RecurringExpenseTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    private ExpenseCategory $category;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 07:00:00');
        $this->project = Project::factory()->create();
        [$this->category, $this->supplier] = app(CurrentProject::class)->runAs($this->project, fn () => [
            ExpenseCategory::query()->where('name', 'Rent')->firstOrFail(),
            Supplier::query()->create([
                'document_type' => 'rnc', 'document_number' => '131234569', 'name' => 'Inmobiliaria SRL',
                'currency' => 'DOP', 'credit_days' => 30,
            ]),
        ]);
        $this->as(ProjectRole::Admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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
        return "/api/projects/{$this->project->id}/recurring-expenses{$suffix}";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function data(array $overrides = []): array
    {
        return array_merge([
            'expense_category_id' => $this->category->id, 'description' => 'Office rent', 'amount' => '25000.00', 'currency' => 'DOP',
            'payment_terms' => 'credit', 'supplier_id' => $this->supplier->id, 'day_of_month' => 1,
        ], $overrides);
    }

    /** @return list<Expense> */
    private function drafts(): array
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Expense::query()->orderBy('id')->get()->all());
    }

    public function test_the_admin_creates_lists_changes_and_deletes_a_monthly_expense(): void
    {
        $id = $this->postJson($this->url(), $this->data())->assertCreated()
            ->assertJsonPath('description', 'Office rent')->assertJsonPath('day_of_month', 1)->assertJsonPath('active', true)
            ->assertJsonPath('last_generated_month', null)->json('id');

        $this->getJson($this->url())->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.supplier.name', 'Inmobiliaria SRL');
        $this->patchJson($this->url("/{$id}"), $this->data(['amount' => '26000.00', 'active' => false]))->assertOk()
            ->assertJsonPath('amount', '26000.00')->assertJsonPath('active', false);
        $this->deleteJson($this->url("/{$id}"))->assertNoContent();
        $this->getJson($this->url())->assertJsonCount(0, 'data');
    }

    public function test_it_checks_the_data(): void
    {
        $this->postJson($this->url(), $this->data(['day_of_month' => 29]))->assertUnprocessable()->assertJsonValidationErrors('day_of_month');
        $this->postJson($this->url(), $this->data(['amount' => '0']))->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->postJson($this->url(), $this->data(['supplier_id' => null]))->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $this->postJson($this->url(), $this->data(['payment_terms' => 'cash', 'supplier_id' => null]))->assertCreated();
    }

    public function test_only_the_admin_keeps_them(): void
    {
        $id = $this->postJson($this->url(), $this->data())->json('id');
        $this->as(ProjectRole::Operator);
        $this->getJson($this->url())->assertForbidden();
        $this->postJson($this->url(), $this->data())->assertForbidden();
        $this->patchJson($this->url("/{$id}"), $this->data())->assertForbidden();
        $this->deleteJson($this->url("/{$id}"))->assertForbidden();
    }

    public function test_the_day_arrives_and_a_draft_dated_that_day_is_made_once_a_month(): void
    {
        $this->postJson($this->url(), $this->data(['day_of_month' => 1]))->assertCreated();
        $this->postJson($this->url(), $this->data(['description' => 'Gym', 'day_of_month' => 15]))->assertCreated();

        $this->assertSame(1, app(RecurringExpenses::class)->generate());
        $this->assertSame(0, app(RecurringExpenses::class)->generate());
        $drafts = $this->drafts();
        $this->assertCount(1, $drafts);
        $this->assertSame('Office rent', $drafts[0]->description);
        $this->assertSame('2026-12-01', $drafts[0]->expense_date->toDateString());
        $this->assertSame(ExpenseStatus::Draft, $drafts[0]->status);
        $this->assertSame('2026-12-31', $drafts[0]->due_date?->toDateString());
        $this->assertSame('25000.00', $drafts[0]->amount_dop);
        $this->assertNotNull($drafts[0]->created_by);

        Carbon::setTestNow('2026-12-15 07:00:00');
        $this->assertSame(1, app(RecurringExpenses::class)->generate());
        Carbon::setTestNow('2027-01-02 07:00:00');
        $this->assertSame(1, app(RecurringExpenses::class)->generate());
        $this->assertCount(3, $this->drafts());
    }

    public function test_a_switched_off_one_and_an_archived_project_make_nothing(): void
    {
        $id = $this->postJson($this->url(), $this->data())->json('id');
        $this->patchJson($this->url("/{$id}"), $this->data(['active' => false]))->assertOk();
        $this->assertSame(0, app(RecurringExpenses::class)->generate());

        $this->patchJson($this->url("/{$id}"), $this->data(['active' => true]))->assertOk();
        $this->project->forceFill(['archived_at' => now()])->save();
        $this->assertSame(0, app(RecurringExpenses::class)->generate());
        $this->assertCount(0, $this->drafts());
    }

    public function test_a_dollar_expense_waits_for_the_rate_of_the_day(): void
    {
        $this->postJson($this->url(), $this->data(['currency' => 'USD', 'amount' => '100.00', 'payment_terms' => 'cash', 'supplier_id' => null]))->assertCreated();

        $this->assertSame(0, app(RecurringExpenses::class)->generate());
        $this->assertCount(0, $this->drafts());

        app(CurrentProject::class)->runAs($this->project, fn () => DailyRate::query()->create([
            'rate_date' => '2026-12-03', 'dop_per_usd' => '60.000000',
        ]));
        $this->assertSame(1, app(RecurringExpenses::class)->generate());
        $this->assertSame('6000.00', $this->drafts()[0]->amount_dop);
    }

    public function test_a_category_in_use_by_a_monthly_expense_is_kept(): void
    {
        $this->postJson($this->url(), $this->data())->assertCreated();
        $this->deleteJson("/api/projects/{$this->project->id}/expense-categories/{$this->category->id}")->assertStatus(409);
    }

    public function test_a_supplier_in_use_by_a_monthly_expense_is_kept(): void
    {
        $this->postJson($this->url(), $this->data())->assertCreated();
        $this->deleteJson("/api/projects/{$this->project->id}/suppliers/{$this->supplier->id}")->assertStatus(409);
    }

    public function test_another_project_has_its_own_monthly_expenses(): void
    {
        $this->postJson($this->url(), $this->data())->assertCreated();
        $other = Project::factory()->create();
        $this->assertSame(0, app(CurrentProject::class)->runAs($other, fn () => RecurringExpense::query()->count()));
    }
}
