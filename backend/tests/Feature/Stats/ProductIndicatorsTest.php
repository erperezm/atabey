<?php

namespace Tests\Feature\Stats;

use App\Models\Batch;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProfitMethod;
use App\Projects\ProjectRole;
use App\Stats\Indicators\DaysOfCover;
use App\Stats\Indicators\ExpiryRisk;
use App\Stats\Indicators\InventoryDays;
use App\Stats\Indicators\ProductAbc;
use App\Stats\Indicators\ProductsBelowMargin;
use App\Stats\Indicators\TiedUpCapital;
use App\Stats\Period;
use App\Stock\StockLedger;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/**
 * The product indicators of the dashboard (ATB-14.3), on known data. Today is 2026-12-20 and the
 * period is the 30 days up to it (2026-11-21 to 2026-12-20).
 */
class ProductIndicatorsTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Location $general;

    private User $seller;

    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));
        $this->project = Project::factory()->create(['profit_method' => ProfitMethod::Margin->value, 'profit_percent' => '25']);
        $this->general = $this->generalLocation($this->project);
        $this->seller = User::factory()->create();
        app(Members::class)->add($this->project, $this->seller, ProjectRole::Operator);
        app(CurrentProject::class)->set($this->project);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function period(string $from = '2026-11-21', string $to = '2026-12-20'): Period
    {
        return new Period(Carbon::parse($from)->startOfDay(), Carbon::parse($to)->startOfDay());
    }

    /** Stock of a product that came in on a day, in a batch of its own. */
    private function stock(Product $product, string $quantity, string $day = '2026-12-01', ?string $expiry = null, string $cost = '10.0000'): Batch
    {
        Carbon::setTestNow(Carbon::parse("{$day} 09:00:00", config('app.timezone')));
        $batch = $this->batch($this->project, $product, $expiry, 'L'.++$this->number);
        $batch->update(['unit_cost' => $cost]);
        app(StockLedger::class)->receive($batch, $this->general, $quantity);
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));

        return $batch;
    }

    /** A sale of one line, with its net amount and cost; voided ones are kept to see they are ignored. */
    private function sale(Product $product, string $day, string $quantity, string $net, string $cost, bool $voided = false): void
    {
        $sale = Sale::query()->create([
            'number' => ++$this->number, 'idempotency_key' => "k{$this->number}", 'seller_id' => $this->seller->id,
            'warehouse_id' => $this->general->warehouse_id, 'sold_on' => $day, 'payment_type' => 'cash',
            'subtotal' => $net, 'discount_total' => '0', 'itbis_total' => '0', 'total' => $net, 'cost_total' => $cost, 'profit_total' => '0',
        ]);
        $sale->lines()->create([
            'position' => 1, 'product_id' => $product->id, 'quantity' => $quantity, 'base_quantity' => $quantity, 'unit_price' => '1',
            'discount_percent' => 0, 'itbis_rate' => 0, 'discount_amount' => 0, 'net_amount' => $net, 'itbis_amount' => 0, 'total' => $net, 'cost' => $cost,
        ]);
        if ($voided) {
            $sale->forceFill(['voided_at' => now(), 'void_reason' => 'test'])->save();
        }
    }

    public function test_products_below_the_target_margin_are_counted_with_their_gap(): void
    {
        $good = $this->product($this->project, 'GOOD');
        $weak = $this->product($this->project, 'WEAK');
        $own = $this->product($this->project, 'OWN');
        $own->update(['profit_percent' => '10']);
        $voided = $this->product($this->project, 'VOID');
        $this->sale($good, '2026-12-05', '10', '1000', '700');      // 30%: above 25%.
        $this->sale($weak, '2026-12-05', '10', '1000', '800');      // 20%: below 25%.
        $this->sale($own, '2026-12-06', '10', '1000', '880');       // 12%: above its own 10%.
        $this->sale($voided, '2026-12-06', '10', '1000', '990', true); // Voided: ignored.
        $this->sale($weak, '2026-10-01', '10', '1000', '990');      // Outside the period.

        $indicator = app(ProductsBelowMargin::class);

        $this->assertSame('1', $indicator->value($this->period()));
        $row = $indicator->detail($this->period())['rows'][0];
        $this->assertSame(['product' => 'Product WEAK', 'net' => '1000.00', 'cost' => '800.00', 'margin' => '20.00', 'target' => '25.00'], $row);
    }

    public function test_a_markup_target_is_turned_into_the_margin_it_gives(): void
    {
        $this->project->forceFill(['profit_method' => ProfitMethod::Markup->value])->save(); // 25% over cost is 20% of the price.
        app(CurrentProject::class)->set($this->project->fresh());
        $a = $this->product($this->project, 'A');
        $b = $this->product($this->project, 'B');
        $this->sale($a, '2026-12-05', '1', '1000', '790'); // 21%: above 20%.
        $this->sale($b, '2026-12-05', '1', '1000', '810'); // 19%: below.

        $detail = app(ProductsBelowMargin::class)->detail($this->period());

        $this->assertCount(1, $detail['rows']);
        $this->assertSame('20.00', $detail['rows'][0]['target']);
    }

    public function test_the_abc_analysis_classifies_products_by_the_share_of_profit(): void
    {
        // Profits: 700, 200, 60, 40 of 1000 in total, plus one product that lost money.
        foreach ([['P1', '700'], ['P2', '200'], ['P3', '60'], ['P4', '40'], ['P5', '-50']] as [$code, $profit]) {
            $this->sale($this->product($this->project, $code), '2026-12-10', '1', (string) (1000 + (int) $profit), '1000');
        }
        $this->sale($this->product($this->project, 'P6'), '2026-12-10', '1', '5000', '1', true); // Voided: ignored.

        $indicator = app(ProductAbc::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame(['A', 'A', 'B', 'C', 'C'], array_column($rows, 'class')); // 70 (A), 90 (A: crosses 80), 96 (B: starts below 95), then C.
        $this->assertSame(['70.00', '20.00', '6.00', '4.00', '0.00'], array_column($rows, 'share'));
        $this->assertSame(['70.00', '90.00', '96.00', '100.00', '100.00'], array_column($rows, 'cumulative'));
        $this->assertSame('2', $indicator->value($this->period()));
    }

    public function test_days_of_inventory_and_turnover_follow_the_cost_sold(): void
    {
        $fast = $this->product($this->project, 'FAST');
        $slow = $this->product($this->project, 'SLOW');
        $this->stock($fast, '100', '2026-12-01', null, '10.0000'); // 1000 in stock.
        $this->stock($slow, '300', '2026-12-01', null, '10.0000'); // 3000 in stock.
        $this->sale($fast, '2026-12-10', '30', '600', '300');       // Cost sold 300 in 30 days.

        $indicator = app(InventoryDays::class);
        $rows = $indicator->detail($this->period())['rows'];

        // The whole stock (4000) at 10 per day: 400 days. FAST alone: 1000 at 10 per day = 100 days, turned 0.30 times.
        $this->assertSame('400.0', $indicator->value($this->period()));
        $this->assertSame(['Product FAST', 'Product SLOW'], array_column($rows, 'product'));
        $this->assertSame(['100.0', null], array_column($rows, 'days'));
        $this->assertSame('0.30', $rows[0]['turnover']);
    }

    public function test_days_of_inventory_look_at_the_stock_of_the_end_of_the_period(): void
    {
        $product = $this->product($this->project, 'P');
        $batch = $this->stock($product, '100', '2026-11-01');
        $this->sale($product, '2026-11-15', '10', '200', '100');
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00', config('app.timezone')));
        app(StockLedger::class)->issue($batch, $this->general, '90'); // Sold out after the period before ended.
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));

        // On 2026-11-30 (the previous period) there were 100 units; today only 10.
        $before = $this->period('2026-11-01', '2026-11-30');

        $this->assertSame('300.0', app(InventoryDays::class)->value($before)); // 1000 / (100 / 30).
        // A period ending on the 10th, after the issue: 10 units (100) left, 100 sold in its 30 days.
        $this->assertSame('30.0', app(InventoryDays::class)->value($this->period('2026-11-11', '2026-12-10')));
    }

    public function test_tied_up_capital_counts_the_stock_of_products_that_stopped_selling(): void
    {
        $moving = $this->product($this->project, 'MOVING');
        $idle60 = $this->product($this->project, 'IDLE60');
        $idle90 = $this->product($this->project, 'IDLE90');
        $never = $this->product($this->project, 'NEVER');
        $fresh = $this->product($this->project, 'FRESH');
        foreach ([$moving, $idle60, $idle90, $never, $fresh] as $product) {
            $this->stock($product, '10', '2026-06-01'); // 100 each.
        }
        $this->stock($fresh, '10', '2026-12-10');       // Another 100, new: but the older batch makes the first entry old.
        $this->sale($moving, '2026-12-15', '1', '20', '10');
        $this->sale($idle60, '2026-10-20', '1', '20', '10'); // 61 days ago.
        $this->sale($idle90, '2026-09-01', '1', '20', '10');
        $this->sale($fresh, '2026-12-18', '1', '20', '10');

        $indicator = app(TiedUpCapital::class);
        $detail = $indicator->detail($this->period());

        $rows = array_column($detail['rows'], null, 'product');
        $this->assertSame(['Product IDLE60', 'Product IDLE90', 'Product NEVER'], $this->sorted(array_keys($rows)));
        $this->assertSame('300.00', $indicator->value($this->period())); // 3 products of 100 each.
        $this->assertSame('0.00', $rows['Product IDLE60']['idle_90_value']);
        $this->assertSame('100.00', $rows['Product IDLE90']['idle_90_value']);
        $this->assertSame('100.00', $rows['Product NEVER']['idle_90_value']);
        $this->assertNull($rows['Product NEVER']['last_sale']);
    }

    public function test_a_new_product_that_has_not_sold_yet_is_not_idle(): void
    {
        $this->stock($this->product($this->project, 'NEW'), '10', '2026-12-10');

        $this->assertSame('0.00', app(TiedUpCapital::class)->value($this->period()));
    }

    public function test_the_value_at_risk_of_expiring_follows_the_pace_of_sales_first_to_expire_first(): void
    {
        $product = $this->product($this->project, 'P');
        $this->sale($product, '2026-12-10', '30', '300', '150'); // 1 per day over the 30 days.
        $soon = $this->stock($product, '10', '2026-12-01', '2026-12-30', '10.0000');   // 10 days left: sells 10, nothing at risk.
        $later = $this->stock($product, '40', '2026-12-01', '2027-01-19', '20.0000');  // 30 days left: 30 sold before it, 10 by the first batch, so 20 of 40 go.
        $this->stock($product, '5', '2026-12-01', '2026-12-01', '10.0000');            // Expired already: all 5 are lost.
        $this->stock($product, '99', '2026-12-01', null);                              // No expiry date: not at risk.

        $indicator = app(ExpiryRisk::class);
        $rows = array_column($indicator->detail($this->period())['rows'], null, 'batch');

        $this->assertCount(2, $rows); // The later batch and the expired one.
        $this->assertSame('20.000', $rows[$later->batch_number]['at_risk']);
        $this->assertSame('400.00', $rows[$later->batch_number]['at_risk_value']);
        $this->assertArrayNotHasKey($soon->batch_number, $rows);
        $this->assertSame('450.00', $indicator->value($this->period())); // 400 + the expired 5 at 10.
    }

    public function test_days_of_cover_suggest_what_to_order_for_products_running_low(): void
    {
        $low = $this->product($this->project, 'LOW');
        $enough = $this->product($this->project, 'ENOUGH');
        $nothing = $this->product($this->project, 'NOTHING');
        $this->stock($low, '30', '2026-12-01');     // Sells 3 per day: 10 days of cover.
        $this->stock($enough, '300', '2026-12-01'); // Sells 3 per day: 100 days.
        $this->stock($nothing, '5', '2026-12-01');  // Never sold: no pace, not listed.
        $this->sale($low, '2026-12-10', '90', '900', '450');
        $this->sale($enough, '2026-12-10', '90', '900', '450');

        $indicator = app(DaysOfCover::class);
        $detail = $indicator->detail($this->period());

        $this->assertSame('1', $indicator->value($this->period()));
        $this->assertSame(['product' => 'Product LOW', 'stock' => '30.000', 'per_day' => '3.000', 'cover_days' => '10.0', 'suggested_order' => '60'], $detail['rows'][0]);
    }

    public function test_the_indicators_are_on_the_dashboard_with_their_details(): void
    {
        $this->actingAs($this->seller, 'web');
        $weak = $this->product($this->project, 'WEAK');
        $this->sale($weak, '2026-12-05', '10', '1000', '900');

        $dashboard = $this->getJson("/api/projects/{$this->project->id}/dashboard?category=sales&preset=last_30_days")->assertOk();
        $this->assertSame(['products_below_margin', 'product_abc'], array_slice(array_column($dashboard->json('indicators'), 'key'), 0, 2));
        $dashboard->assertJsonPath('indicators.0.value', '1')->assertJsonPath('indicators.0.has_detail', true);

        $this->getJson("/api/projects/{$this->project->id}/dashboard/sales/products_below_margin?preset=last_30_days")->assertOk()
            ->assertJsonPath('columns.0', ['key' => 'product', 'format' => 'text'])
            ->assertJsonPath('rows.0.product', 'Product WEAK');
        $this->getJson("/api/projects/{$this->project->id}/dashboard/sales/nothing")->assertNotFound();
        $this->getJson("/api/projects/{$this->project->id}/dashboard/finance/products_below_margin")->assertForbidden();
        $this->getJson("/api/projects/{$this->project->id}/dashboard/elsewhere/products_below_margin")->assertNotFound();
    }

    public function test_another_project_does_not_see_these_figures(): void
    {
        $this->sale($this->product($this->project, 'WEAK'), '2026-12-05', '10', '1000', '900');
        $other = Project::factory()->create();
        $this->generalLocation($other);
        app(CurrentProject::class)->set($other);

        $this->assertSame('0', app(ProductsBelowMargin::class)->value($this->period()));
        $this->assertSame([], app(ProductAbc::class)->detail($this->period())['rows']);
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
