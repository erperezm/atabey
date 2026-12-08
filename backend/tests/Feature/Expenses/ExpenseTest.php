<?php

namespace Tests\Feature\Expenses;

use App\Audit\Activity;
use App\Models\DailyRate;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Money\DailyRates;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Illuminate\Support\Carbon;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** General expenses: drafts, confirmation, dollars, credit, ownership, isolation (ATB-5.8). */
class ExpenseTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    private ExpenseCategory $category;

    private Supplier $supplier;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->project = Project::factory()->create();
        [$this->category, $this->supplier] = app(CurrentProject::class)->runAs($this->project, fn () => [
            ExpenseCategory::query()->where('name', 'Rent')->firstOrFail(),
            Supplier::query()->create([
                'document_type' => 'rnc', 'document_number' => '131234569', 'name' => 'Inmobiliaria SRL',
                'currency' => 'DOP', 'credit_days' => 30,
            ]),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function as(ProjectRole $role): static
    {
        $this->user = User::factory()->create();
        app(Members::class)->add($this->project, $this->user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->user, 'web');
    }

    private function url(string $suffix = ''): string
    {
        return "/api/projects/{$this->project->id}/expenses{$suffix}";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function data(array $overrides = []): array
    {
        return array_merge([
            'expense_date' => '2026-12-05',
            'expense_category_id' => $this->category->id,
            'description' => 'December rent',
            'amount' => 15000,
            'currency' => 'DOP',
            'payment_terms' => 'cash',
        ], $overrides);
    }

    private function setRate(string $rate = '58.500000'): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => app(DailyRates::class)->set('2026-12-08', $rate, null));
    }

    public function test_an_operator_saves_a_draft_in_pesos(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data(['receipt_number' => 'B0100000001', 'type_606' => '03']))
            ->assertCreated()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('number', null)
            ->assertJsonPath('category.name', 'Rent')
            ->assertJsonPath('amount', '15000.00')
            ->assertJsonPath('exchange_rate', '1.000000')
            ->assertJsonPath('amount_dop', '15000.00')
            ->assertJsonPath('payment_terms', 'cash')
            ->assertJsonPath('due_date', null)
            ->assertJsonPath('receipt_number', 'B0100000001')
            ->assertJsonPath('type_606', '03')
            ->assertJsonPath('created_by.id', $this->user->id)
            ->assertJsonPath('editable', true);
    }

    public function test_a_dollar_expense_takes_the_rate_of_the_day_and_is_blocked_without_it(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data(['currency' => 'USD', 'amount' => '100.50']))
            ->assertUnprocessable()->assertJsonValidationErrors('exchange_rate');
        $this->assertDatabaseCount('expenses', 0);

        $this->setRate('58.500000');
        $this->postJson($this->url(), $this->data(['currency' => 'USD', 'amount' => '100.50']))
            ->assertCreated()
            ->assertJsonPath('exchange_rate', '58.500000')
            ->assertJsonPath('amount', '100.50')
            ->assertJsonPath('amount_dop', '5879.25');
    }

    public function test_a_credit_expense_needs_a_supplier_and_falls_due_after_its_credit_days(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['payment_terms' => 'credit']))
            ->assertJsonValidationErrors('supplier_id');
        $this->postJson($this->url(), $this->data(['payment_terms' => 'credit', 'supplier_id' => $this->supplier->id]))
            ->assertCreated()
            ->assertJsonPath('supplier.name', 'Inmobiliaria SRL')
            ->assertJsonPath('due_date', '2027-01-04');
    }

    public function test_a_cash_expense_may_still_name_its_supplier(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data(['supplier_id' => $this->supplier->id]))
            ->assertCreated()->assertJsonPath('supplier.id', $this->supplier->id)->assertJsonPath('due_date', null);
    }

    public function test_the_data_is_checked(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['description' => '']))->assertJsonValidationErrors('description');
        $this->postJson($this->url(), $this->data(['amount' => 0]))->assertJsonValidationErrors('amount');
        $this->postJson($this->url(), $this->data(['amount' => -5]))->assertJsonValidationErrors('amount');
        $this->postJson($this->url(), $this->data(['amount' => '10.123']))->assertJsonValidationErrors('amount');
        $this->postJson($this->url(), $this->data(['currency' => 'EUR']))->assertJsonValidationErrors('currency');
        $this->postJson($this->url(), $this->data(['payment_terms' => 'barter']))->assertJsonValidationErrors('payment_terms');
        $this->postJson($this->url(), $this->data(['type_606' => '12']))->assertJsonValidationErrors('type_606');
        $this->postJson($this->url(), $this->data(['expense_date' => '2026-12-09']))->assertJsonValidationErrors('expense_date');
        $this->postJson($this->url(), $this->data(['expense_date' => '08/12/2026']))->assertJsonValidationErrors('expense_date');
    }

    public function test_category_and_supplier_must_belong_to_the_project(): void
    {
        $other = Project::factory()->create();
        [$category, $supplier] = app(CurrentProject::class)->runAs($other, fn () => [
            ExpenseCategory::query()->firstOrFail(),
            Supplier::query()->create(['document_type' => 'rnc', 'document_number' => '101010101', 'name' => 'Foreign', 'currency' => 'DOP', 'credit_days' => 0]),
        ]);
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['expense_category_id' => $category->id]))->assertJsonValidationErrors('expense_category_id');
        $this->postJson($this->url(), $this->data(['supplier_id' => $supplier->id]))->assertJsonValidationErrors('supplier_id');
    }

    public function test_an_operator_edits_their_own_draft_and_the_amounts_follow(): void
    {
        $this->setRate();
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), $this->data())->json('id');

        $this->patchJson($this->url("/{$id}"), $this->data(['currency' => 'USD', 'amount' => 10, 'description' => 'Changed']))
            ->assertOk()->assertJsonPath('description', 'Changed')->assertJsonPath('amount_dop', '585.00');
    }

    public function test_an_operator_cannot_change_someone_elses_draft_but_an_admin_can(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), $this->data())->json('id');

        $this->as(ProjectRole::Operator)->patchJson($this->url("/{$id}"), $this->data())->assertForbidden();
        $this->postJson($this->url("/{$id}/confirm"))->assertForbidden();
        $this->getJson($this->url("/{$id}"))->assertOk()->assertJsonPath('editable', false);

        $this->as(ProjectRole::Admin)->patchJson($this->url("/{$id}"), $this->data(['description' => 'Fixed by admin']))
            ->assertOk()->assertJsonPath('editable', true);
    }

    public function test_confirming_gives_the_next_number_and_locks_the_expense(): void
    {
        $this->as(ProjectRole::Operator);
        $first = $this->postJson($this->url(), $this->data())->json('id');
        $second = $this->postJson($this->url(), $this->data(['description' => 'Water']))->json('id');

        $this->postJson($this->url("/{$second}/confirm"))->assertOk()
            ->assertJsonPath('status', 'confirmed')->assertJsonPath('number', 'EXP-000001')->assertJsonPath('editable', false);
        $this->postJson($this->url("/{$first}/confirm"))->assertOk()->assertJsonPath('number', 'EXP-000002');

        $this->assertNotNull(Expense::withoutGlobalScopes()->find($first)?->confirmed_at);
        $this->patchJson($this->url("/{$first}"), $this->data())->assertStatus(409);
        $this->postJson($this->url("/{$first}/confirm"))->assertStatus(409);
    }

    public function test_confirming_a_dollar_expense_needs_todays_rate_and_uses_it(): void
    {
        $this->setRate('58.000000');
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), $this->data(['currency' => 'USD', 'amount' => 100]))->json('id');

        // The day moves on and nobody has set the new rate yet.
        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->postJson($this->url("/{$id}/confirm"))->assertUnprocessable()->assertJsonValidationErrors('exchange_rate');
        $this->assertSame('draft', Expense::withoutGlobalScopes()->find($id)?->status->value);

        app(CurrentProject::class)->runAs($this->project, fn () => DailyRate::query()->create([
            'rate_date' => '2026-12-09', 'dop_per_usd' => '59.000000',
        ]));
        $this->postJson($this->url("/{$id}/confirm"))->assertOk()
            ->assertJsonPath('exchange_rate', '59.000000')->assertJsonPath('amount_dop', '5900.00');
    }

    public function test_only_an_admin_deletes_and_only_a_draft(): void
    {
        $this->as(ProjectRole::Operator);
        $draft = $this->postJson($this->url(), $this->data())->json('id');
        $confirmed = $this->postJson($this->url(), $this->data())->json('id');
        $this->postJson($this->url("/{$confirmed}/confirm"));

        $this->deleteJson($this->url("/{$draft}"))->assertForbidden();
        $this->as(ProjectRole::Admin);
        $this->deleteJson($this->url("/{$draft}"))->assertNoContent();
        $this->deleteJson($this->url("/{$confirmed}"))->assertStatus(409);
        $this->assertDatabaseMissing('expenses', ['id' => $draft]);
    }

    public function test_a_viewer_reads_but_cannot_create(): void
    {
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url())->assertOk();
        $this->postJson($this->url(), $this->data())->assertForbidden();
    }

    public function test_the_list_is_newest_first_and_filters_and_searches(): void
    {
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->data(['expense_date' => '2026-11-01', 'description' => 'Old water bill']));
        $this->postJson($this->url(), $this->data(['expense_date' => '2026-12-02', 'description' => 'Fuel', 'receipt_number' => 'B01-77']));
        $confirmed = $this->postJson($this->url(), $this->data(['expense_date' => '2026-12-04', 'description' => 'Rent', 'supplier_id' => $this->supplier->id]))->json('id');
        $this->postJson($this->url("/{$confirmed}/confirm"));

        $this->getJson($this->url())->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.description', 'Rent')->assertJsonPath('data.2.description', 'Old water bill');
        $this->getJson($this->url('?status=confirmed'))->assertJsonCount(1, 'data');
        $this->getJson($this->url('?status=draft'))->assertJsonCount(2, 'data');
        $this->getJson($this->url('?q=water'))->assertJsonCount(1, 'data');
        $this->getJson($this->url('?q=b01-77'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.description', 'Fuel');
        $this->getJson($this->url('?q=inmobiliaria'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.description', 'Rent');
        $this->getJson($this->url('?from=2026-12-01&to=2026-12-03'))->assertJsonCount(1, 'data');
        $this->getJson($this->url("?supplier_id={$this->supplier->id}"))->assertJsonCount(1, 'data');
        $this->getJson($this->url("?category_id={$this->category->id}"))->assertJsonCount(3, 'data');
        $this->getJson($this->url('?q=%25'))->assertJsonCount(0, 'data');
    }

    public function test_an_expense_of_another_project_cannot_be_reached(): void
    {
        $other = Project::factory()->create();
        $foreign = app(CurrentProject::class)->runAs($other, fn () => Expense::query()->create([
            'expense_date' => '2026-12-01', 'expense_category_id' => ExpenseCategory::query()->firstOrFail()->id,
            'description' => 'x', 'payment_terms' => 'cash', 'currency' => 'DOP', 'exchange_rate' => '1.000000',
            'amount' => 10, 'amount_dop' => 10,
        ]));
        $this->as(ProjectRole::Admin);

        $this->getJson($this->url("/{$foreign->id}"))->assertNotFound();
        $this->patchJson($this->url("/{$foreign->id}"), $this->data())->assertNotFound();
        $this->postJson($this->url("/{$foreign->id}/confirm"))->assertNotFound();
        $this->deleteJson($this->url("/{$foreign->id}"))->assertNotFound();
    }

    public function test_a_supplier_with_expenses_cannot_be_deleted(): void
    {
        $this->as(ProjectRole::Admin);
        $this->postJson($this->url(), $this->data(['supplier_id' => $this->supplier->id]))->assertCreated();

        $this->deleteJson("/api/projects/{$this->project->id}/suppliers/{$this->supplier->id}")->assertStatus(409)
            ->assertJsonPath('message', 'This supplier has expenses or purchases. Void or delete them first.');
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/expenses');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/expenses', $this->data());
    }

    public function test_changes_go_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), $this->data())->json('id');
        $this->patchJson($this->url("/{$id}"), $this->data(['description' => 'Changed']));
        $this->postJson($this->url("/{$id}/confirm"));

        $events = Activity::query()->where('log_name', 'expenses')->where('subject_id', $id)->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'updated', 'updated'], $events);
    }

    public function test_a_confirmed_expense_is_voided_once_with_a_reason(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), $this->data())->assertCreated()->json('id');
        $this->postJson($this->url("/{$id}/void"), ['reason' => 'Too early'])->assertStatus(409);
        $this->postJson($this->url("/{$id}/confirm"))->assertOk();

        $this->postJson($this->url("/{$id}/void"), [])->assertJsonValidationErrors('reason');
        $this->postJson($this->url("/{$id}/void"), ['reason' => 'Paid twice'])
            ->assertOk()->assertJsonPath('status', 'voided')->assertJsonPath('voided.reason', 'Paid twice')
            ->assertJsonPath('number', 'EXP-000001');
        $this->postJson($this->url("/{$id}/void"), ['reason' => 'Again'])->assertStatus(409);
        $this->getJson($this->url('?status=voided'))->assertJsonCount(1, 'data');

        $this->as(ProjectRole::Viewer)->postJson($this->url("/{$id}/void"), ['reason' => 'No right'])->assertForbidden();
    }

    public function test_an_admin_deletes_a_voided_expense_but_not_a_confirmed_one(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), $this->data())->assertCreated()->json('id');
        $this->postJson($this->url("/{$id}/confirm"))->assertOk();

        $this->as(ProjectRole::Admin)->deleteJson($this->url("/{$id}"))->assertStatus(409);
        $this->postJson($this->url("/{$id}/void"), ['reason' => 'Paid twice'])->assertOk();
        $this->deleteJson($this->url("/{$id}"))->assertNoContent();

        $this->assertSame(0, Expense::query()->count());
    }
}
