<?php

namespace Tests\Feature\Payables;

use App\Models\Category;
use App\Models\ExpenseCategory;
use App\Models\Location;
use App\Models\Payable;
use App\Models\Product;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Payables\PayableStatus;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Warehouse\DefaultLocation;
use Illuminate\Support\Carbon;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Debts to suppliers created by credit purchases and expenses (ATB-10.1). */
class PayableTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    private Supplier $supplier;

    private Product $product;

    private Location $location;

    private ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->project = Project::factory()->create();
        $this->location = app(DefaultLocation::class)->ensureFor($this->project);
        [$this->supplier, $this->product, $this->category] = app(CurrentProject::class)->runAs($this->project, function (): array {
            $category = Category::query()->firstOrCreate(['name' => 'Fungicides']);
            $unit = Unit::query()->firstOrCreate(['name' => 'Bottle'], ['symbol' => 'btl']);

            return [
                Supplier::query()->create([
                    'document_type' => 'rnc', 'document_number' => '131234569', 'name' => 'Agro Import SRL',
                    'currency' => 'DOP', 'credit_days' => 30,
                ]),
                Product::query()->create([
                    'code' => 'FUN-001', 'name' => 'Fungicide', 'category_id' => $category->id, 'unit_id' => $unit->id,
                    'itbis_applies' => true, 'tracks_expiry' => true, 'min_stock' => '0', 'active' => true,
                ]),
                ExpenseCategory::query()->where('name', 'Rent')->firstOrFail(),
            ];
        });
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

    private function url(string $path): string
    {
        return "/api/projects/{$this->project->id}/{$path}";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function purchaseData(array $overrides = [], string $quantity = '20'): array
    {
        return array_merge([
            'purchase_date' => '2026-12-05', 'supplier_id' => $this->supplier->id, 'kind' => 'container',
            'payment_terms' => 'credit', 'currency' => 'DOP',
            'lines' => [[
                'product_id' => $this->product->id, 'quantity' => $quantity, 'unit_cost' => '150.5000',
                'batch_number' => 'L-1', 'expiry_date' => '2027-12-01', 'location_id' => $this->location->id,
            ]],
        ], $overrides);
    }

    /** @param array<string, mixed> $overrides */
    private function confirmedPurchase(array $overrides = []): int
    {
        $id = $this->postJson($this->url('purchases'), $this->purchaseData($overrides))->assertCreated()->json('id');
        $this->postJson($this->url("purchases/{$id}/confirm"))->assertOk();

        return $id;
    }

    /** @param array<string, mixed> $overrides */
    private function confirmedExpense(array $overrides = []): int
    {
        $id = $this->postJson($this->url('expenses'), array_merge([
            'expense_date' => '2026-12-05', 'expense_category_id' => $this->category->id, 'description' => 'Rent',
            'amount' => 15000, 'currency' => 'DOP', 'payment_terms' => 'credit', 'supplier_id' => $this->supplier->id,
        ], $overrides))->assertCreated()->json('id');
        $this->postJson($this->url("expenses/{$id}/confirm"))->assertOk();

        return $id;
    }

    private function payable(): Payable
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Payable::query()->firstOrFail());
    }

    public function test_confirming_a_credit_purchase_creates_a_payable_due_after_the_credit_days(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->confirmedPurchase();

        $this->getJson($this->url('payables'))->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.source.type', 'purchase')
            ->assertJsonPath('data.0.source.id', $id)
            ->assertJsonPath('data.0.supplier.name', 'Agro Import SRL')
            ->assertJsonPath('data.0.amount', '3010.00')
            ->assertJsonPath('data.0.amount_paid', '0.00')
            ->assertJsonPath('data.0.balance', '3010.00')
            ->assertJsonPath('data.0.issued_on', '2026-12-05')
            ->assertJsonPath('data.0.due_date', '2027-01-04')
            ->assertJsonPath('data.0.status', 'open')
            ->assertJsonPath('data.0.overdue', false);
    }

    public function test_a_draft_or_cash_purchase_owes_nothing(): void
    {
        $this->as(ProjectRole::Admin);
        $this->postJson($this->url('purchases'), $this->purchaseData())->assertCreated();
        $this->confirmedPurchase(['payment_terms' => 'cash']);

        $this->getJson($this->url('payables'))->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_a_credit_expense_creates_a_payable_in_its_own_currency(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->confirmedExpense();

        $this->getJson($this->url('payables'))->assertOk()
            ->assertJsonPath('data.0.source.type', 'expense')
            ->assertJsonPath('data.0.source.id', $id)
            ->assertJsonPath('data.0.amount', '15000.00')
            ->assertJsonPath('data.0.currency', 'DOP')
            ->assertJsonPath('data.0.due_date', '2027-01-04');
    }

    public function test_voiding_the_purchase_cancels_the_payable(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->confirmedPurchase();

        $this->postJson($this->url("purchases/{$id}/void"), ['reason' => 'Wrong supplier'])->assertOk();

        $this->assertSame(PayableStatus::Voided, $this->payable()->status);
        $this->getJson($this->url('payables?status=voided'))->assertOk()
            ->assertJsonPath('data.0.balance', '0.00');
    }

    public function test_voiding_the_expense_cancels_the_payable_and_deleting_it_removes_it(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->confirmedExpense();

        $this->postJson($this->url("expenses/{$id}/void"), ['reason' => 'Duplicated'])->assertOk();
        $this->assertSame(PayableStatus::Voided, $this->payable()->status);

        $this->deleteJson($this->url("expenses/{$id}"))->assertNoContent();
        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => Payable::query()->count()));
    }

    public function test_a_payable_with_payments_blocks_voiding_its_document(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->confirmedPurchase();
        $payable = $this->payable();
        $payable->forceFill(['amount_paid' => '100.00'])->save();

        $this->postJson($this->url("purchases/{$id}/void"), ['reason' => 'Mistake'])->assertStatus(409);
        $this->assertSame(PayableStatus::Open, $this->payable()->status);
    }

    public function test_correcting_the_purchase_updates_the_debt_but_not_below_what_was_paid(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->confirmedPurchase();

        $this->putJson($this->url("purchases/{$id}/correct"), $this->purchaseData([], '10') + ['reason' => 'Fewer boxes'])->assertOk();
        $this->assertSame('1505.00', $this->payable()->amount);

        $this->payable()->forceFill(['amount_paid' => '1000.00'])->save();
        $this->putJson($this->url("purchases/{$id}/correct"), $this->purchaseData([], '2') + ['reason' => 'Fewer again'])->assertStatus(409);
        $this->assertSame('1505.00', $this->payable()->amount);
    }

    public function test_correcting_a_credit_purchase_to_cash_removes_the_debt(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->confirmedPurchase();

        $this->putJson($this->url("purchases/{$id}/correct"), $this->purchaseData(['payment_terms' => 'cash']) + ['reason' => 'Paid at once'])->assertOk();

        $this->getJson($this->url('payables'))->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_overdue_debts_are_flagged_and_filtered(): void
    {
        $this->as(ProjectRole::Admin);
        $this->confirmedPurchase(['purchase_date' => '2026-10-01']);
        $this->confirmedExpense();

        $this->getJson($this->url('payables?overdue=1'))->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.source.type', 'purchase')
            ->assertJsonPath('data.0.overdue', true)
            ->assertJsonPath('data.0.days_overdue', 38);
    }

    public function test_the_list_filters_by_supplier_and_searches_by_name(): void
    {
        $this->as(ProjectRole::Admin);
        $this->confirmedPurchase();

        $this->getJson($this->url('payables?q=agro'))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($this->url('payables?q=zzz'))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($this->url("payables?supplier_id={$this->supplier->id}"))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($this->url('payables?status=paid'))->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_an_admin_moves_the_due_date_but_an_operator_cannot(): void
    {
        $this->as(ProjectRole::Admin);
        $this->confirmedPurchase();
        $payable = $this->payable();

        $this->patchJson($this->url("payables/{$payable->id}"), ['due_date' => '2027-02-15'])->assertOk()
            ->assertJsonPath('due_date', '2027-02-15');

        $this->as(ProjectRole::Operator);
        $this->patchJson($this->url("payables/{$payable->id}"), ['due_date' => '2027-03-01'])->assertForbidden();
        $this->getJson($this->url("payables/{$payable->id}"))->assertOk()->assertJsonPath('due_date', '2027-02-15');
    }

    public function test_a_settled_debt_keeps_its_due_date(): void
    {
        $this->as(ProjectRole::Admin);
        $this->confirmedPurchase();
        $payable = $this->payable();
        $payable->forceFill(['status' => PayableStatus::Paid])->save();

        $this->patchJson($this->url("payables/{$payable->id}"), ['due_date' => '2027-03-01'])->assertStatus(409);
    }

    public function test_a_viewer_can_read_but_not_change(): void
    {
        $this->as(ProjectRole::Admin);
        $this->confirmedPurchase();
        $payable = $this->payable();

        $this->as(ProjectRole::Viewer);
        $this->getJson($this->url('payables'))->assertOk()->assertJsonPath('meta.total', 1);
        $this->patchJson($this->url("payables/{$payable->id}"), ['due_date' => '2027-03-01'])->assertForbidden();
    }

    public function test_payables_of_another_project_are_not_reachable(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/payables');
        $this->assertProjectIsolated('PATCH', '/api/projects/{project}/payables/1', ['due_date' => '2027-01-01']);
    }
}
