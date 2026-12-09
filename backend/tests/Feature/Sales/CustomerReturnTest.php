<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\CustomerReturn;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockBalance;
use App\Stock\StockLedger;
use Brick\Math\BigDecimal;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\ReadsBooks;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Goods a customer brings back: stock, balance, refund and the books (ATB-8.4). */
class CustomerReturnTest extends TestCase
{
    use BuildsStock;
    use ReadsBooks;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private Product $exempt;

    private int $keyCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['itbis_rate' => '18', 'prices_include_itbis' => false]);
        $general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        $this->exempt = $this->product($this->project, 'ORG-001');
        app(CurrentProject::class)->runAs($this->project, function (): void {
            $this->product->update(['sale_price' => '100.0000']);
            $this->exempt->update(['sale_price' => '50.0000', 'itbis_applies' => false]);
        });
        foreach ([$this->product, $this->exempt] as $product) {
            $batch = $this->batch($this->project, $product, now()->addMonths(6)->toDateString(), 'B-'.$product->code);
            app(CurrentProject::class)->runAs($this->project, function () use ($batch, $general): void {
                $batch->update(['unit_cost' => '10.0000']);
                app(StockLedger::class)->receive($batch, $general, '100');
            });
        }
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, ProjectRole::Admin);
        $this->actingAs($user, 'web');
    }

    private function url(string $path = '/sales'): string
    {
        return "/api/projects/{$this->project->id}{$path}";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sale(array $overrides = []): array
    {
        return array_merge([
            'idempotency_key' => 'key-'.++$this->keyCounter.'-abcdefgh',
            'payment_type' => 'cash',
            'lines' => [['product_id' => $this->product->id, 'quantity' => '2'], ['product_id' => $this->exempt->id, 'quantity' => '4']],
        ], $overrides);
    }

    private function stockOf(Product $product): string
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => (string) StockBalance::query()
            ->whereHas('batch', fn ($q) => $q->where('product_id', $product->id))->sum('quantity'));
    }

    /**
     * Sells 2 taxable + 4 exempt (total 436.00, cost 60.00) and returns the sale with its line ids.
     *
     * @return array<string, mixed>
     */
    private function sold(string $type = 'cash', ?Customer $customer = null): array
    {
        $body = $this->sale(['payment_type' => $type] + ($customer === null ? [] : ['customer_id' => $customer->id]));

        return $this->postJson($this->url(), $body)->assertCreated()->json();
    }

    private function customer(): Customer
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->create(['name' => 'Ana', 'preferred_channels' => [], 'credit_days' => 30]));
    }

    /**
     * @param  array<string, mixed>  $sale
     * @param  list<string>  $quantities  Per line, in the order of the sale
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function giveBack(array $sale, array $quantities, array $overrides = []): array
    {
        $lines = [];
        foreach ($sale['lines'] as $index => $line) {
            $lines[] = ['sale_line_id' => $line['id'], 'quantity' => $quantities[$index] ?? '0'];
        }

        return array_merge(['returned_on' => now()->toDateString(), 'reason' => 'Damaged', 'refund_method' => 'cash', 'lines' => $lines], $overrides);
    }

    public function test_a_partial_return_of_a_cash_sale_puts_the_goods_back_and_hands_the_money_back(): void
    {
        $sale = $this->sold();
        $this->assertSame('98.000', $this->stockOf($this->product));

        // One of the two taxable units: 100 + 18 ITBIS back, cost 10.
        $this->postJson($this->url("/sales/{$sale['id']}/returns"), $this->giveBack($sale, ['1']))->assertCreated()
            ->assertJsonPath('number', 1)->assertJsonPath('reference', 'RET-000001')
            ->assertJsonPath('subtotal', '100.00')->assertJsonPath('itbis_total', '18.00')->assertJsonPath('total', '118.00')
            ->assertJsonPath('balance_applied', '0.00')->assertJsonPath('refunded', '118.00')->assertJsonPath('refund_method', 'cash')
            ->assertJsonPath('cost_total', '10.00')->assertJsonCount(1, 'lines');

        $this->assertSame('99.000', $this->stockOf($this->product));
        $this->assertSame([
            '1101' => '318.00', '1301' => '-50.00', '2201' => '-18.00', '4101' => '-200.00', '4102' => '-200.00', '4103' => '100.00', '5101' => '50.00',
        ], $this->books());
    }

    public function test_a_return_on_credit_first_takes_down_what_is_owed_and_the_rest_is_handed_back(): void
    {
        $customer = $this->customer();
        $sale = $this->sold('credit', $customer);

        // Ana owes 436. Returning 118 only reduces the debt: nothing is handed back.
        $this->postJson($this->url("/sales/{$sale['id']}/returns"), $this->giveBack($sale, ['1'], ['refund_method' => null]))->assertCreated()
            ->assertJsonPath('balance_applied', '118.00')->assertJsonPath('refunded', '0.00')->assertJsonPath('refund_method', null);
        $this->getJson($this->url("/sales/{$sale['id']}"))->assertJsonPath('amount_paid', '118.00');

        // She pays 300 of the 318 left; returning the 200 of exempt goods leaves 182 to give back.
        $this->postJson($this->url('/customer-payments'), [
            'customer_id' => $customer->id, 'paid_on' => now()->toDateString(), 'method' => 'transfer',
            'allocations' => [['sale_id' => $sale['id'], 'amount' => '300.00']],
        ])->assertCreated();
        $this->postJson($this->url("/sales/{$sale['id']}/returns"), $this->giveBack($sale, ['0', '4'], ['refund_method' => 'transfer']))->assertCreated()
            ->assertJsonPath('balance_applied', '18.00')->assertJsonPath('refunded', '182.00')->assertJsonPath('refund_method', 'transfer');
    }

    public function test_returning_the_rest_of_a_line_takes_exactly_what_is_left_of_it(): void
    {
        $sale = $this->sold();
        $first = $this->postJson($this->url("/sales/{$sale['id']}/returns"), $this->giveBack($sale, ['0.5']))->assertCreated()->json();
        $second = $this->postJson($this->url("/sales/{$sale['id']}/returns"), $this->giveBack($sale, ['1.5']))->assertCreated()->json();

        $this->assertSame('236.00', (string) BigDecimal::of($first['total'])->plus($second['total']));
        $this->assertSame('100.000', $this->stockOf($this->product));
        $returnable = $this->getJson($this->url("/sales/{$sale['id']}/returnable"))->assertOk();
        $returnable->assertJsonPath('lines.0.remaining', '0.000')->assertJsonPath('lines.0.returned', '2.000')->assertJsonPath('lines.1.remaining', '4.000');
    }

    public function test_it_refuses_what_cannot_come_back(): void
    {
        $sale = $this->sold();
        $url = $this->url("/sales/{$sale['id']}/returns");

        $this->postJson($url, $this->giveBack($sale, ['3']))->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $this->postJson($url, $this->giveBack($sale, ['0', '0']))->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->postJson($url, $this->giveBack($sale, ['1'], ['refund_method' => null]))->assertUnprocessable()->assertJsonValidationErrors('refund_method');
        $this->postJson($url, $this->giveBack($sale, ['1'], ['reason' => '']))->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($url, $this->giveBack($sale, ['1'], ['returned_on' => now()->subDay()->toDateString()]))->assertUnprocessable()->assertJsonValidationErrors('returned_on');

        $other = $this->sold();
        $this->postJson($url, ['returned_on' => now()->toDateString(), 'reason' => 'x', 'refund_method' => 'cash', 'lines' => [['sale_line_id' => $other['lines'][0]['id'], 'quantity' => '1']]])
            ->assertUnprocessable();
        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => CustomerReturn::query()->count()));
        // Only the two sales took stock; the refused returns put nothing back.
        $this->assertSame('96.000', $this->stockOf($this->product));
    }

    public function test_a_voided_sale_cannot_be_returned_and_a_returned_one_cannot_be_voided_or_corrected(): void
    {
        $voided = $this->sold();
        $this->postJson($this->url("/sales/{$voided['id']}/void"), ['reason' => 'Mistake'])->assertOk();
        $this->postJson($this->url("/sales/{$voided['id']}/returns"), $this->giveBack($voided, ['1']))->assertStatus(409);

        $sale = $this->sold();
        $this->postJson($this->url("/sales/{$sale['id']}/returns"), $this->giveBack($sale, ['1']))->assertCreated();
        $this->postJson($this->url("/sales/{$sale['id']}/void"), ['reason' => 'Too late'])->assertStatus(409);
        $this->putJson($this->url("/sales/{$sale['id']}/correct"), $this->sale(['reason' => 'Fix']))->assertStatus(409);
    }

    public function test_the_return_is_listed_and_read_back(): void
    {
        $sale = $this->sold();
        $id = $this->postJson($this->url("/sales/{$sale['id']}/returns"), $this->giveBack($sale, ['1']))->json('id');

        $this->getJson($this->url('/customer-returns'))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->getJson($this->url("/customer-returns?sale_id={$sale['id']}"))->assertJsonPath('meta.total', 1);
        $this->getJson($this->url("/customer-returns/{$id}"))->assertOk()->assertJsonPath('lines.0.quantity', '1.000')->assertJsonPath('lines.0.product.code', $this->product->code);
    }

    public function test_the_viewer_reads_but_cannot_record_a_return_and_the_cost_is_hidden_from_who_cannot_see_it(): void
    {
        $sale = $this->sold();
        $this->postJson($this->url("/sales/{$sale['id']}/returns"), $this->giveBack($sale, ['1']))->assertCreated();

        $viewer = User::factory()->create();
        app(Members::class)->add($this->project, $viewer, ProjectRole::Viewer);
        $this->app['auth']->forgetGuards();
        $this->actingAs($viewer, 'web');
        $this->getJson($this->url('/customer-returns'))->assertOk()->assertJsonMissingPath('data.0.cost_total');
        $this->postJson($this->url("/sales/{$sale['id']}/returns"), $this->giveBack($sale, ['1']))->assertForbidden();
        $this->getJson($this->url("/sales/{$sale['id']}/returnable"))->assertForbidden();
    }
}
