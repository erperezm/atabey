<?php

namespace Tests\Feature\Sales;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockLedger;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Collecting from customers and applying it to their credit invoices (ATB-11.2). */
class CustomerPaymentTest extends TestCase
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

    private function sale_(int $id): Sale
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Sale::query()->findOrFail($id));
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

    public function test_a_partial_collection_lowers_the_balance_and_a_second_one_settles_the_invoice(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Operator);
        $id = $this->credit($customer);

        $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$id, '100.00']]))->assertCreated()
            ->assertJsonPath('number', 'PAY-000001')
            ->assertJsonPath('amount', '100.00')
            ->assertJsonPath('allocations.0.invoice', 'INV-000001')
            ->assertJsonPath('allocations.0.applied', '100.00');
        $this->assertSame('100.00', $this->sale_($id)->amount_paid);
        $this->getJson($this->url("/receivables/{$id}"))->assertJsonPath('balance', '136.00')->assertJsonPath('status', 'open');

        $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$id, '136.00']]))->assertCreated();
        $this->getJson($this->url("/receivables/{$id}"))->assertJsonPath('balance', '0.00')->assertJsonPath('status', 'paid');
    }

    public function test_one_collection_is_applied_to_several_invoices(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Operator);
        $a = $this->credit($customer);
        $b = $this->credit($customer, '1'); // 118.00

        $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$a, '236.00'], [$b, '50.00']]))->assertCreated()
            ->assertJsonPath('amount', '286.00')
            ->assertJsonCount(2, 'allocations');
        $this->assertSame('236.00', $this->sale_($a)->amount_paid);
        $this->assertSame('50.00', $this->sale_($b)->amount_paid);
    }

    public function test_nothing_above_the_balance_is_accepted_and_nothing_is_saved_when_one_line_fails(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Operator);
        $a = $this->credit($customer);
        $b = $this->credit($customer, '1'); // 118.00

        $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$a, '100.00'], [$b, '118.01']]))
            ->assertStatus(422)->assertJsonValidationErrors('allocations.1.amount');

        $this->assertSame('0.00', $this->sale_($a)->amount_paid);
        $this->getJson($this->url('/customer-payments'))->assertJsonPath('meta.total', 0);
    }

    public function test_an_invoice_of_another_customer_a_cash_sale_or_a_settled_invoice_cannot_be_paid(): void
    {
        $ana = $this->customer();
        $other = $this->customer('Rosa');
        $this->as(ProjectRole::Operator);
        $credit = $this->credit($ana);
        $cash = $this->postJson($this->url(), $this->sale())->assertCreated()->json('id');

        $this->postJson($this->url('/customer-payments'), $this->collection($other, [[$credit, '10.00']]))->assertStatus(422);
        $this->postJson($this->url('/customer-payments'), $this->collection($ana, [[$cash, '10.00']]))->assertStatus(422);

        $this->postJson($this->url('/customer-payments'), $this->collection($ana, [[$credit, '236.00']]))->assertCreated();
        $this->postJson($this->url('/customer-payments'), $this->collection($ana, [[$credit, '1.00']]))->assertStatus(422);
    }

    public function test_the_date_cannot_be_in_the_future_and_the_method_must_be_known(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Operator);
        $id = $this->credit($customer);

        $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$id, '10.00']], ['paid_on' => now()->addDay()->toDateString()]))
            ->assertStatus(422)->assertJsonValidationErrors('paid_on');
        $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$id, '10.00']], ['method' => 'bitcoin']))
            ->assertStatus(422)->assertJsonValidationErrors('method');
    }

    public function test_voiding_a_collection_makes_the_invoice_owe_it_again(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Operator);
        $id = $this->credit($customer);
        $paymentId = $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$id, '236.00']]))->assertCreated()->json('id');

        $this->postJson($this->url("/customer-payments/{$paymentId}/void"), ['reason' => 'Bounced check'])->assertOk()
            ->assertJsonPath('voided.reason', 'Bounced check');

        $this->assertSame('0.00', $this->sale_($id)->amount_paid);
        $this->postJson($this->url("/customer-payments/{$paymentId}/void"), ['reason' => 'Again'])->assertStatus(409);
    }

    public function test_a_credit_sale_can_be_voided_once_its_collections_are_voided(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Admin);
        $id = $this->credit($customer);
        $paymentId = $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$id, '100.00']]))->assertCreated()->json('id');

        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Mistake'])->assertStatus(409);
        $this->postJson($this->url("/customer-payments/{$paymentId}/void"), ['reason' => 'Undo'])->assertOk();
        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Mistake'])->assertOk();

        // The sale and its voided collection can then be deleted.
        $this->deleteJson($this->url("/sales/{$id}"))->assertNoContent();
        $this->getJson($this->url('/customer-payments'))->assertJsonPath('data.0.allocations', []);
    }

    public function test_the_payment_taken_at_the_till_is_not_a_collection(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->postJson($this->url(), $this->sale())->assertCreated()->json('id');
        $till = app(CurrentProject::class)->runAs($this->project, fn () => CustomerPayment::query()->firstOrFail());

        $this->getJson($this->url('/customer-payments'))->assertJsonPath('meta.total', 0);
        $this->postJson($this->url("/customer-payments/{$till->id}/void"), ['reason' => 'Nope'])->assertStatus(409);
        $this->getJson($this->url("/customer-payments/{$till->id}"))->assertNotFound();
        $this->assertSame('236.00', $this->sale_($id)->amount_paid);
    }

    public function test_only_a_voided_collection_is_deleted_and_only_by_an_admin(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Operator);
        $id = $this->credit($customer);
        $paymentId = $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$id, '100.00']]))->assertCreated()->json('id');

        $this->deleteJson($this->url("/customer-payments/{$paymentId}"))->assertForbidden();

        $this->as(ProjectRole::Admin);
        $this->deleteJson($this->url("/customer-payments/{$paymentId}"))->assertStatus(409);
        $this->postJson($this->url("/customer-payments/{$paymentId}/void"), ['reason' => 'Duplicate'])->assertOk();
        $this->deleteJson($this->url("/customer-payments/{$paymentId}"))->assertNoContent();
        $this->getJson($this->url('/customer-payments'))->assertJsonPath('meta.total', 0);
    }

    public function test_the_list_filters_by_customer_and_voided(): void
    {
        $ana = $this->customer();
        $rosa = $this->customer('Rosa');
        $this->as(ProjectRole::Operator);
        $a = $this->credit($ana);
        $r = $this->credit($rosa);
        $this->postJson($this->url('/customer-payments'), $this->collection($ana, [[$a, '10.00']]))->assertCreated();
        $second = $this->postJson($this->url('/customer-payments'), $this->collection($rosa, [[$r, '20.00']]))->assertCreated()->json('id');
        $this->postJson($this->url("/customer-payments/{$second}/void"), ['reason' => 'Oops'])->assertOk();

        $this->getJson($this->url('/customer-payments'))->assertJsonPath('meta.total', 2);
        $this->getJson($this->url("/customer-payments?customer_id={$ana->id}"))->assertJsonPath('meta.total', 1);
        $this->getJson($this->url('/customer-payments?voided=1'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.customer.name', 'Rosa');
        $this->getJson($this->url('/customer-payments?voided=0'))->assertJsonPath('meta.total', 1);
    }

    public function test_a_viewer_reads_but_cannot_collect(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Admin);
        $id = $this->credit($customer);

        $this->as(ProjectRole::Viewer);
        $this->getJson($this->url('/customer-payments'))->assertOk();
        $this->postJson($this->url('/customer-payments'), $this->collection($customer, [[$id, '10.00']]))->assertForbidden();
    }

    public function test_collections_of_another_project_are_not_reachable(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/customer-payments');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/customer-payments', ['customer_id' => 1]);
        $this->assertProjectIsolated('POST', '/api/projects/{project}/customer-payments/1/void', ['reason' => 'x']);
    }
}
