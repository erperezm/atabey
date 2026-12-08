<?php

namespace Tests\Feature\Payables;

use App\Models\Category;
use App\Models\Payable;
use App\Models\Product;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Money\DailyRates;
use App\Payables\PayableStatus;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Warehouse\DefaultLocation;
use Illuminate\Support\Carbon;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Paying suppliers: partial and full payments, several debts, dollars, voiding (ATB-10.2). */
class SupplierPaymentTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    private Supplier $supplier;

    private Product $product;

    private int $location;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->project = Project::factory()->create();
        $this->location = app(DefaultLocation::class)->ensureFor($this->project)->id;
        [$this->supplier, $this->product] = app(CurrentProject::class)->runAs($this->project, function (): array {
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

    private function setRate(string $date, string $rate): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => app(DailyRates::class)->set($date, $rate, null));
    }

    /** Moves the clock to a later day and gives it its rate. */
    private function dayWithRate(string $date, string $rate): void
    {
        Carbon::setTestNow("{$date} 10:00:00");
        $this->setRate($date, $rate);
    }

    /** A confirmed purchase on credit of 20 units at `$cost`; returns its payable. */
    private function debt(string $cost = '150.0000', string $currency = 'DOP', string $date = '2026-12-05'): Payable
    {
        $id = $this->postJson($this->url('purchases'), [
            'purchase_date' => $date, 'supplier_id' => $this->supplier->id, 'kind' => 'container',
            'payment_terms' => 'credit', 'currency' => $currency,
            'lines' => [[
                'product_id' => $this->product->id, 'quantity' => '20', 'unit_cost' => $cost,
                'batch_number' => 'L-'.uniqid(), 'expiry_date' => '2027-12-01', 'location_id' => $this->location,
            ]],
        ])->assertCreated()->json('id');
        $this->postJson($this->url("purchases/{$id}/confirm"))->assertOk();

        return app(CurrentProject::class)->runAs($this->project, fn () => Payable::query()->where('source_id', $id)->firstOrFail());
    }

    /**
     * @param  list<array{0: Payable, 1: string}>  $parts
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payment(array $parts, array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplier->id, 'paid_on' => '2026-12-08', 'method' => 'transfer',
            'reference' => 'TRF-889', 'currency' => 'DOP',
            'allocations' => array_map(fn (array $p): array => ['payable_id' => $p[0]->id, 'amount' => $p[1]], $parts),
        ], $overrides);
    }

    private function fresh(Payable $payable): Payable
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => $payable->fresh());
    }

    public function test_a_partial_payment_lowers_the_balance_and_a_second_one_settles_it(): void
    {
        $this->as(ProjectRole::Operator);
        $debt = $this->debt(); // 3000.00

        $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '1000.00']]))->assertCreated()
            ->assertJsonPath('number', 'SPY-000001')
            ->assertJsonPath('amount', '1000.00')
            ->assertJsonPath('amount_dop', '1000.00')
            ->assertJsonPath('allocations.0.applied', '1000.00')
            ->assertJsonPath('allocations.0.exchange_difference', '0.00');
        $this->assertSame('1000.00', $this->fresh($debt)->amount_paid);
        $this->assertSame(PayableStatus::Open, $this->fresh($debt)->status);

        $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '2000.00']]))->assertCreated()
            ->assertJsonPath('number', 'SPY-000002');
        $this->assertSame(PayableStatus::Paid, $this->fresh($debt)->status);
        $this->getJson($this->url("payables/{$debt->id}"))->assertJsonPath('balance', '0.00');
    }

    public function test_one_payment_is_applied_to_several_invoices(): void
    {
        $this->as(ProjectRole::Operator);
        $a = $this->debt('100.0000');
        $b = $this->debt('50.0000');

        $this->postJson($this->url('supplier-payments'), $this->payment([[$a, '2000.00'], [$b, '400.00']]))->assertCreated()
            ->assertJsonPath('amount', '2400.00')
            ->assertJsonCount(2, 'allocations');

        $this->assertSame(PayableStatus::Paid, $this->fresh($a)->status);
        $this->assertSame('400.00', $this->fresh($b)->amount_paid);
    }

    public function test_nothing_above_the_balance_is_accepted(): void
    {
        $this->as(ProjectRole::Operator);
        $debt = $this->debt(); // 3000.00

        $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '3000.01']]))
            ->assertStatus(422)->assertJsonValidationErrors('allocations.0.amount');
        $this->assertSame('0.00', $this->fresh($debt)->amount_paid);
    }

    public function test_a_payment_is_all_or_nothing(): void
    {
        $this->as(ProjectRole::Operator);
        $a = $this->debt();
        $b = $this->debt('10.0000'); // 200.00

        $this->postJson($this->url('supplier-payments'), $this->payment([[$a, '100.00'], [$b, '500.00']]))->assertStatus(422);

        $this->assertSame('0.00', $this->fresh($a)->amount_paid);
        $this->getJson($this->url('supplier-payments'))->assertJsonPath('meta.total', 0);
    }

    public function test_a_debt_of_another_supplier_or_a_settled_one_cannot_be_paid(): void
    {
        $this->as(ProjectRole::Operator);
        $debt = $this->debt();
        $other = app(CurrentProject::class)->runAs($this->project, fn () => Supplier::query()->create([
            'document_type' => 'rnc', 'document_number' => '101010101', 'name' => 'Other SRL', 'currency' => 'DOP', 'credit_days' => 0,
        ]));

        $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '10.00']], ['supplier_id' => $other->id]))
            ->assertStatus(422)->assertJsonValidationErrors('allocations.0.amount');

        $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '3000.00']]))->assertCreated();
        $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '1.00']]))->assertStatus(422);
    }

    public function test_a_dollar_debt_paid_in_pesos_shows_the_exchange_difference(): void
    {
        $this->setRate('2026-12-08', '58.000000');
        $this->as(ProjectRole::Operator);
        $debt = $this->debt('10.0000', 'USD'); // 200.00 USD booked at 58
        $this->dayWithRate('2026-12-10', '60.000000');

        $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '100.00']], ['paid_on' => '2026-12-10']))->assertCreated()
            ->assertJsonPath('exchange_rate', '60.000000')
            ->assertJsonPath('amount', '6000.00')
            ->assertJsonPath('allocations.0.applied', '100.00')
            ->assertJsonPath('allocations.0.paid', '6000.00')
            ->assertJsonPath('allocations.0.exchange_difference', '200.00');

        $this->assertSame('100.00', $this->fresh($debt)->amount_paid);
        $this->assertSame('USD', $this->fresh($debt)->currency);
    }

    public function test_dollars_pay_a_dollar_debt_and_never_a_peso_one(): void
    {
        $this->setRate('2026-12-08', '58.000000');
        $this->as(ProjectRole::Operator);
        $usd = $this->debt('10.0000', 'USD');
        $dop = $this->debt();
        $this->dayWithRate('2026-12-10', '57.000000');

        $this->postJson($this->url('supplier-payments'), $this->payment([[$usd, '50.00']], ['currency' => 'USD', 'paid_on' => '2026-12-10']))->assertCreated()
            ->assertJsonPath('amount', '50.00')
            ->assertJsonPath('amount_dop', '2850.00')
            ->assertJsonPath('allocations.0.exchange_difference', '-50.00');

        $this->postJson($this->url('supplier-payments'), $this->payment([[$dop, '50.00']], ['currency' => 'USD', 'paid_on' => '2026-12-10']))
            ->assertStatus(422)->assertJsonValidationErrors('allocations.0.amount');
    }

    public function test_paying_dollars_needs_the_rate_of_that_day(): void
    {
        $this->setRate('2026-12-05', '58.000000');
        $this->setRate('2026-12-08', '58.500000');
        $this->as(ProjectRole::Operator);
        $debt = $this->debt('10.0000', 'USD');

        $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '10.00']], ['paid_on' => '2026-12-07']))
            ->assertStatus(422)->assertJsonValidationErrors('paid_on');
        $this->assertSame('0.00', $this->fresh($debt)->amount_paid);
    }

    public function test_the_payment_date_cannot_be_in_the_future(): void
    {
        $this->as(ProjectRole::Operator);
        $debt = $this->debt();

        $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '10.00']], ['paid_on' => '2026-12-09']))
            ->assertStatus(422)->assertJsonValidationErrors('paid_on');
    }

    public function test_voiding_a_payment_owes_the_debt_again(): void
    {
        $this->as(ProjectRole::Operator);
        $debt = $this->debt();
        $id = $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '3000.00']]))->assertCreated()->json('id');
        $this->assertSame(PayableStatus::Paid, $this->fresh($debt)->status);

        $this->postJson($this->url("supplier-payments/{$id}/void"), ['reason' => 'Wrong account'])->assertOk()
            ->assertJsonPath('voided.reason', 'Wrong account');
        $this->assertSame('0.00', $this->fresh($debt)->amount_paid);
        $this->assertSame(PayableStatus::Open, $this->fresh($debt)->status);

        $this->postJson($this->url("supplier-payments/{$id}/void"), ['reason' => 'Again'])->assertStatus(409);
    }

    public function test_a_debt_with_payments_blocks_voiding_its_purchase_until_the_payment_is_voided(): void
    {
        $this->as(ProjectRole::Admin);
        $debt = $this->debt();
        $paymentId = $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '100.00']]))->assertCreated()->json('id');

        $this->postJson($this->url("purchases/{$debt->source_id}/void"), ['reason' => 'Mistake'])->assertStatus(409);

        $this->postJson($this->url("supplier-payments/{$paymentId}/void"), ['reason' => 'Undo'])->assertOk();
        $this->postJson($this->url("purchases/{$debt->source_id}/void"), ['reason' => 'Mistake'])->assertOk();
        $this->assertSame(PayableStatus::Voided, $this->fresh($debt)->status);
    }

    public function test_only_a_voided_payment_is_deleted_and_only_by_an_admin(): void
    {
        $this->as(ProjectRole::Operator);
        $debt = $this->debt();
        $id = $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '100.00']]))->assertCreated()->json('id');

        $this->deleteJson($this->url("supplier-payments/{$id}"))->assertForbidden();

        $this->as(ProjectRole::Admin);
        $this->deleteJson($this->url("supplier-payments/{$id}"))->assertStatus(409);
        $this->postJson($this->url("supplier-payments/{$id}/void"), ['reason' => 'Duplicate'])->assertOk();
        $this->deleteJson($this->url("supplier-payments/{$id}"))->assertNoContent();
        $this->getJson($this->url('supplier-payments'))->assertJsonPath('meta.total', 0);
    }

    public function test_the_list_filters_by_supplier_and_voided(): void
    {
        $this->as(ProjectRole::Operator);
        $debt = $this->debt();
        $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '100.00']]))->assertCreated();
        $id = $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '200.00']]))->assertCreated()->json('id');
        $this->postJson($this->url("supplier-payments/{$id}/void"), ['reason' => 'Oops'])->assertOk();

        $this->getJson($this->url('supplier-payments'))->assertJsonPath('meta.total', 2);
        $this->getJson($this->url('supplier-payments?voided=0'))->assertJsonPath('meta.total', 1);
        $this->getJson($this->url('supplier-payments?voided=1'))->assertJsonPath('meta.total', 1);
        $this->getJson($this->url("supplier-payments?supplier_id={$this->supplier->id}"))->assertJsonPath('meta.total', 2);
        $this->getJson($this->url('supplier-payments?supplier_id=999999'))->assertJsonPath('meta.total', 0);
    }

    public function test_a_viewer_reads_but_cannot_pay(): void
    {
        $this->as(ProjectRole::Admin);
        $debt = $this->debt();

        $this->as(ProjectRole::Viewer);
        $this->getJson($this->url('supplier-payments'))->assertOk();
        $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, '10.00']]))->assertForbidden();
    }

    public function test_payments_of_another_project_are_not_reachable(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/supplier-payments');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/supplier-payments', ['supplier_id' => 1]);
        $this->assertProjectIsolated('POST', '/api/projects/{project}/supplier-payments/1/void', ['reason' => 'x']);
    }
}
