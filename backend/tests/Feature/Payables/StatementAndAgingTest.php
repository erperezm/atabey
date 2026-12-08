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
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Warehouse\DefaultLocation;
use Illuminate\Support\Carbon;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The statement of a supplier and the aging of what is owed (ATB-10.3, ATB-10.4). */
class StatementAndAgingTest extends TestCase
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

    private function pay(Payable $debt, string $amount, string $date = '2026-12-08'): int
    {
        return $this->postJson($this->url('supplier-payments'), $this->payment([[$debt, $amount]], ['paid_on' => $date]))->assertCreated()->json('id');
    }

    public function test_the_statement_lists_invoices_and_payments_with_a_running_balance(): void
    {
        $this->as(ProjectRole::Operator);
        $first = $this->debt('100.0000', 'DOP', '2026-12-01'); // 2000.00
        $this->debt('50.0000', 'DOP', '2026-12-03'); // 1000.00
        $this->pay($first, '500.00', '2026-12-05');

        $this->getJson($this->url("suppliers/{$this->supplier->id}/statement"))->assertOk()
            ->assertJsonPath('supplier.name', 'Agro Import SRL')
            ->assertJsonPath('currencies.0.currency', 'DOP')
            ->assertJsonPath('currencies.0.opening', '0.00')
            ->assertJsonPath('currencies.0.invoiced', '3000.00')
            ->assertJsonPath('currencies.0.paid', '500.00')
            ->assertJsonPath('currencies.0.closing', '2500.00')
            ->assertJsonCount(3, 'lines')
            ->assertJsonPath('lines.0.type', 'invoice')
            ->assertJsonPath('lines.0.balance', '2000.00')
            ->assertJsonPath('lines.1.balance', '3000.00')
            ->assertJsonPath('lines.2.type', 'payment')
            ->assertJsonPath('lines.2.payment', '500.00')
            ->assertJsonPath('lines.2.balance', '2500.00');
    }

    public function test_a_date_range_starts_from_the_balance_before_it(): void
    {
        $this->as(ProjectRole::Operator);
        $first = $this->debt('100.0000', 'DOP', '2026-11-20'); // 2000.00
        $this->pay($first, '500.00', '2026-11-25');
        $this->debt('50.0000', 'DOP', '2026-12-03'); // 1000.00

        $this->getJson($this->url("suppliers/{$this->supplier->id}/statement?from=2026-12-01&to=2026-12-31"))->assertOk()
            ->assertJsonPath('currencies.0.opening', '1500.00')
            ->assertJsonPath('currencies.0.invoiced', '1000.00')
            ->assertJsonPath('currencies.0.paid', '0.00')
            ->assertJsonPath('currencies.0.closing', '2500.00')
            ->assertJsonCount(1, 'lines');
    }

    public function test_voided_payments_and_cancelled_debts_do_not_appear(): void
    {
        $this->as(ProjectRole::Admin);
        $kept = $this->debt('100.0000');
        $cancelled = $this->debt('50.0000');
        $paymentId = $this->pay($kept, '500.00');
        $this->postJson($this->url("supplier-payments/{$paymentId}/void"), ['reason' => 'Mistake'])->assertOk();
        $this->postJson($this->url("purchases/{$cancelled->source_id}/void"), ['reason' => 'Mistake'])->assertOk();

        $this->getJson($this->url("suppliers/{$this->supplier->id}/statement"))->assertOk()
            ->assertJsonCount(1, 'lines')
            ->assertJsonPath('currencies.0.closing', '2000.00');
    }

    public function test_each_currency_keeps_its_own_balance(): void
    {
        $this->setRate('2026-12-08', '58.000000');
        $this->as(ProjectRole::Operator);
        $this->debt('100.0000');
        $this->debt('10.0000', 'USD'); // 200.00 USD

        $currencies = collect($this->getJson($this->url("suppliers/{$this->supplier->id}/statement"))->assertOk()->json('currencies'))->keyBy('currency');
        $this->assertSame('2000.00', $currencies['DOP']['closing']);
        $this->assertSame('200.00', $currencies['USD']['closing']);
    }

    public function test_the_statement_of_another_projects_supplier_is_not_found(): void
    {
        $this->as(ProjectRole::Operator);
        $other = Project::factory()->create();
        $foreign = app(CurrentProject::class)->runAs($other, fn () => Supplier::query()->create([
            'document_type' => 'rnc', 'document_number' => '101010101', 'name' => 'Foreign', 'currency' => 'DOP', 'credit_days' => 0,
        ]));

        $this->getJson($this->url("suppliers/{$foreign->id}/statement"))->assertNotFound();
        $this->assertProjectIsolated('GET', '/api/projects/{project}/suppliers/1/statement');
    }

    public function test_the_aging_groups_what_is_owed_by_days_overdue(): void
    {
        $this->as(ProjectRole::Operator);
        // Credit days are 30, so these fall due on 2026-12-31, 2026-11-20 (18 days late), 2026-10-31 (38), 2026-09-21 (78) and 2026-07-01 (160).
        $this->debt('1.0000', 'DOP', '2026-12-01'); // 20.00 not yet due
        $this->debt('2.0000', 'DOP', '2026-10-21'); // 40.00 18 days late
        $this->debt('3.0000', 'DOP', '2026-10-01'); // 60.00 38 days late
        $this->debt('4.0000', 'DOP', '2026-08-22'); // 80.00 78 days late
        $this->debt('5.0000', 'DOP', '2026-06-01'); // 100.00 160 days late

        $this->getJson($this->url('payables/aging'))->assertOk()
            ->assertJsonPath('as_of', '2026-12-08')
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.supplier.name', 'Agro Import SRL')
            ->assertJsonPath('rows.0.current', '20.00')
            ->assertJsonPath('rows.0.d1_30', '40.00')
            ->assertJsonPath('rows.0.d31_60', '60.00')
            ->assertJsonPath('rows.0.d61_90', '80.00')
            ->assertJsonPath('rows.0.d90_plus', '100.00')
            ->assertJsonPath('rows.0.total', '300.00')
            ->assertJsonPath('totals.0.total', '300.00');
    }

    public function test_the_aging_counts_only_what_is_left_to_pay_and_can_look_at_another_day(): void
    {
        $this->as(ProjectRole::Operator);
        $debt = $this->debt('10.0000', 'DOP', '2026-10-01'); // 200.00 due 2026-10-31
        $this->pay($debt, '50.00');

        $this->getJson($this->url('payables/aging'))->assertOk()->assertJsonPath('rows.0.d31_60', '150.00');
        $this->getJson($this->url('payables/aging?as_of=2026-10-15'))->assertOk()->assertJsonPath('rows.0.current', '150.00');

        $this->pay($debt, '150.00');
        $this->getJson($this->url('payables/aging'))->assertOk()->assertJsonCount(0, 'rows');
    }

    public function test_the_aging_keeps_currencies_apart(): void
    {
        $this->setRate('2026-12-08', '58.000000');
        $this->as(ProjectRole::Operator);
        $this->debt('1.0000');
        $this->debt('1.0000', 'USD'); // 20.00 USD

        $totals = collect($this->getJson($this->url('payables/aging'))->assertOk()->json('totals'))->keyBy('currency');
        $this->assertSame('20.00', $totals['DOP']['total']);
        $this->assertSame('20.00', $totals['USD']['total']);
    }

    public function test_the_aging_is_isolated_by_project(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/payables/aging');
    }
}
