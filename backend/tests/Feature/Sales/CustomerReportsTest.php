<?php

namespace Tests\Feature\Sales;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockLedger;
use Illuminate\Support\Carbon;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The statement of a customer and the aging of what customers owe (ATB-11.3, ATB-11.4). */
class CustomerReportsTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private Location $general;

    /** Expires first, costs 10. */
    private Batch $early;

    /** Expires later, costs 12. */
    private Batch $late;

    private int $keyCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->project = Project::factory()->create(['itbis_rate' => '18', 'prices_include_itbis' => false]);
        $this->general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->update(['sale_price' => '100.0000']));
        $this->early = $this->batch($this->project, $this->product, now()->addMonths(2)->toDateString(), 'EARLY');
        $this->late = $this->batch($this->project, $this->product, now()->addMonths(8)->toDateString(), 'LATE');
        app(CurrentProject::class)->runAs($this->project, fn () => $this->late->update(['unit_cost' => '12.0000']));
        $this->stock($this->early, '5');
        $this->stock($this->late, '20');
    }

    private function stock(Batch $batch, string $quantity, ?Location $location = null): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->receive($batch, $location ?? $this->general, $quantity));
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $path = '/sales'): string
    {
        return "/api/projects/{$this->project->id}{$path}";
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sale(array $line = [], array $overrides = []): array
    {
        return array_merge([
            'idempotency_key' => 'key-'.++$this->keyCounter.'-abcdefgh',
            'payment_type' => 'cash',
            'lines' => [array_merge(['product_id' => $this->product->id, 'quantity' => '2'], $line)],
        ], $overrides);
    }

    private function customer(string $name = 'Ana'): Customer
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->create([
            'name' => $name, 'preferred_channels' => [], 'credit_days' => 30,
        ]));
    }

    /** A credit invoice of 236.00 to the customer. */
    private function credit(Customer $customer, string $quantity = '2'): int
    {
        return $this->postJson($this->url(), $this->sale(['quantity' => $quantity], ['payment_type' => 'credit', 'customer_id' => $customer->id]))
            ->assertCreated()->json('id');
    }

    /**
     * @param  list<array{0: int, 1: string}>  $parts
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function collection(Customer $customer, array $parts, array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $customer->id, 'paid_on' => now()->toDateString(), 'method' => 'transfer', 'reference' => 'TRF-1',
            'allocations' => array_map(fn (array $p): array => ['sale_id' => $p[0], 'amount' => $p[1]], $parts),
        ], $overrides);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_statement_lists_invoices_and_collections_with_a_running_balance(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Operator);
        $a = $this->credit($customer); // 236.00
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$a, '100.00']]))->assertCreated();

        $this->getJson($this->url("/customers/{$customer->id}/statement"))->assertOk()
            ->assertJsonPath('customer.name', 'Ana')
            ->assertJsonPath('opening', '0.00')
            ->assertJsonPath('invoiced', '236.00')
            ->assertJsonPath('paid', '100.00')
            ->assertJsonPath('closing', '136.00')
            ->assertJsonCount(2, 'lines')
            ->assertJsonPath('lines.0.type', 'invoice')
            ->assertJsonPath('lines.0.document', 'INV-000001')
            ->assertJsonPath('lines.0.balance', '236.00')
            ->assertJsonPath('lines.1.type', 'payment')
            ->assertJsonPath('lines.1.document', 'PAY-000001')
            ->assertJsonPath('lines.1.reference', 'TRF-1')
            ->assertJsonPath('lines.1.balance', '136.00');
    }

    public function test_a_date_range_starts_from_the_balance_before_it(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Operator);
        $a = $this->credit($customer);
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$a, '100.00']]))->assertCreated();

        $this->getJson($this->url("/customers/{$customer->id}/statement?from=2026-12-09"))->assertOk()
            ->assertJsonPath('opening', '236.00')
            ->assertJsonPath('invoiced', '0.00')
            ->assertJsonPath('paid', '100.00')
            ->assertJsonPath('closing', '136.00')
            ->assertJsonCount(1, 'lines');
        $this->getJson($this->url("/customers/{$customer->id}/statement?from=2026-12-10&to=2026-12-01"))->assertUnprocessable();
    }

    public function test_cash_sales_voided_invoices_and_voided_collections_do_not_appear(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Admin);
        $this->postJson($this->url(), $this->sale([], ['customer_id' => $customer->id]))->assertCreated();
        $a = $this->credit($customer);
        $b = $this->credit($customer, '1');
        $payment = $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$a, '100.00']]))->assertCreated()->json('id');
        $this->postJson($this->url("/customer-payments/{$payment}/void"), ['reason' => 'Wrong amount'])->assertOk();
        $this->postJson($this->url("/sales/{$b}/void"), ['reason' => 'Returned'])->assertOk();

        $this->getJson($this->url("/customers/{$customer->id}/statement"))->assertOk()
            ->assertJsonCount(1, 'lines')
            ->assertJsonPath('lines.0.document', 'INV-000002')
            ->assertJsonPath('closing', '236.00');
    }

    public function test_the_statement_of_another_projects_customer_is_not_found(): void
    {
        $this->as(ProjectRole::Operator);
        $other = Project::factory()->create();
        $foreign = app(CurrentProject::class)->runAs($other, fn () => Customer::query()->create([
            'name' => 'Foreign', 'preferred_channels' => [], 'credit_days' => 0,
        ]));

        $this->getJson($this->url("/customers/{$foreign->id}/statement"))->assertNotFound();
        $this->assertProjectIsolated('GET', '/api/projects/{project}/customers/1/statement');
    }

    public function test_the_aging_groups_what_is_owed_by_days_overdue(): void
    {
        $ana = $this->customer();
        $luis = $this->customer('Luis');
        $this->as(ProjectRole::Operator);
        $this->credit($ana); // 236.00, due 2027-01-07
        $this->credit($ana, '1'); // 118.00, due 2027-01-07
        $this->credit($luis); // 236.00, due 2027-01-07

        $this->getJson($this->url('/receivables/aging?as_of=2027-01-01'))->assertOk()
            ->assertJsonPath('rows.0.customer.name', 'Ana')
            ->assertJsonPath('rows.0.current', '354.00')
            ->assertJsonPath('rows.0.total', '354.00')
            ->assertJsonPath('totals.current', '590.00');

        $this->getJson($this->url('/receivables/aging?as_of=2027-01-27'))->assertOk()
            ->assertJsonPath('rows.0.current', '0.00')
            ->assertJsonPath('rows.0.d1_30', '354.00')
            ->assertJsonPath('rows.1.customer.name', 'Luis')
            ->assertJsonPath('totals.d1_30', '590.00');

        $this->getJson($this->url('/receivables/aging?as_of=2027-04-30'))->assertOk()
            ->assertJsonPath('totals.d90_plus', '590.00');
    }

    public function test_the_aging_counts_only_what_is_left_to_pay(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Operator);
        $a = $this->credit($customer);
        $b = $this->credit($customer, '1');
        $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$a, '236.00'], [$b, '18.00']]))->assertCreated();
        $this->postJson($this->url(), $this->sale([], ['customer_id' => $customer->id]))->assertCreated(); // cash

        $this->getJson($this->url('/receivables/aging?as_of=2026-12-09'))->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.total', '100.00')
            ->assertJsonPath('totals.total', '100.00');
    }

    public function test_the_aging_is_isolated_by_project(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/receivables/aging');
    }
}
