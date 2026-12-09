<?php

namespace Tests\Feature\Stats;

use App\Models\Category;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\ShrinkageReason;
use App\Models\Supplier;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stats\Indicators\CategoryMargin;
use App\Stats\Indicators\NetProfit;
use App\Stats\Indicators\PurchaseVsExpected;
use App\Stats\Period;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The profitability indicators of the dashboard (ATB-14.7), on known data. Today is 2026-12-20, the period the 30 days up to it. */
class ProfitabilityIndicatorsTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private User $seller;

    private int $warehouseId;

    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));
        $this->project = Project::factory()->create(['profit_percent' => '25', 'itbis_rate' => '18', 'prices_include_itbis' => false]);
        $this->warehouseId = $this->generalLocation($this->project)->warehouse_id;
        $this->seller = User::factory()->create();
        app(Members::class)->add($this->project, $this->seller, ProjectRole::Admin);
        app(CurrentProject::class)->set($this->project);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function period(): Period
    {
        return new Period(Carbon::parse('2026-11-21')->startOfDay(), Carbon::parse('2026-12-20')->startOfDay());
    }

    private function sale(string $day, string $profit, bool $voided = false): void
    {
        $sale = Sale::query()->create([
            'number' => ++$this->number, 'idempotency_key' => "k{$this->number}", 'seller_id' => $this->seller->id,
            'warehouse_id' => $this->warehouseId, 'sold_on' => $day, 'payment_type' => 'cash',
            'subtotal' => '1000', 'discount_total' => '0', 'itbis_total' => '0', 'total' => '1000', 'cost_total' => '0', 'profit_total' => $profit,
        ]);
        if ($voided) {
            $sale->forceFill(['voided_at' => now(), 'void_reason' => 'test'])->save();
        }
    }

    private function expense(string $day, string $amount, string $status = 'confirmed'): void
    {
        $category = ExpenseCategory::query()->firstOrCreate(['name' => 'Rent']);
        DB::table('expenses')->insert([
            'project_id' => $this->project->id, 'status' => $status, 'number' => ++$this->number, 'expense_date' => $day, 'expense_category_id' => $category->id,
            'description' => 'x', 'payment_terms' => 'cash', 'currency' => 'DOP', 'exchange_rate' => '1', 'amount' => $amount, 'amount_dop' => $amount,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_net_profit_is_sales_profit_minus_expenses_and_shrinkage_with_a_monthly_trend(): void
    {
        $this->sale('2026-12-05', '900');
        $this->sale('2026-12-06', '999', true);          // Voided.
        $this->sale('2026-11-10', '400');                // November.
        $this->sale('2026-06-10', '5000');               // Before the six months.
        $this->expense('2026-12-10', '300');
        $this->expense('2026-12-11', '999', 'draft');    // Not confirmed.
        $this->expense('2026-11-12', '100');
        $product = $this->product($this->project);
        $batch = $this->batch($this->project, $product);
        $reason = ShrinkageReason::query()->firstOrCreate(['name' => 'Lost']);
        DB::table('shrinkages')->insert([
            'project_id' => $this->project->id, 'batch_id' => $batch->id, 'location_id' => $this->generalLocation($this->project)->id,
            'shrinkage_reason_id' => $reason->id, 'quantity' => '5', 'unit_cost' => '10', 'total_cost' => '50', 'created_at' => '2026-12-12 09:00:00', 'updated_at' => now(),
        ]);

        $indicator = app(NetProfit::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('550.00', $indicator->value($this->period())); // 900 - 300 - 50 in the period (December only).
        $this->assertSame(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], array_column($rows, 'month'));
        $this->assertSame(['month' => '2026-11', 'sales_profit' => '400.00', 'expenses' => '100.00', 'shrinkage' => '0.00', 'net' => '300.00'], $rows[4]);
        $this->assertSame(['month' => '2026-12', 'sales_profit' => '900.00', 'expenses' => '300.00', 'shrinkage' => '50.00', 'net' => '550.00'], $rows[5]);
        $this->assertSame('0.00', $rows[0]['net']);
    }

    public function test_margin_per_category_comes_with_the_period_before(): void
    {
        $seeds = Category::query()->create(['name' => 'Seeds']);
        $tools = Category::query()->create(['name' => 'Tools']);
        $seed = $this->product($this->project, 'SEED');
        $seed->update(['category_id' => $seeds->id]);
        $tool = $this->product($this->project, 'TOOL');
        $tool->update(['category_id' => $tools->id]);

        $this->line($seed, '2026-12-01', '1000', '700');  // 30% now.
        $this->line($seed, '2026-11-01', '1000', '800');  // 20% before (period 10-22 to 11-20).
        $this->line($tool, '2026-12-02', '500', '400');   // 20%; nothing before.
        $this->line($tool, '2026-12-03', '999', '1', true); // Voided.

        $indicator = app(CategoryMargin::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('26.67', $indicator->value($this->period())); // 400 of 1500.
        $this->assertSame(['category' => 'Seeds', 'net' => '1000.00', 'margin' => '30.00', 'previous_margin' => '20.00', 'change_points' => '10.00'], $rows[0]);
        $this->assertSame(['category' => 'Tools', 'net' => '500.00', 'margin' => '20.00', 'previous_margin' => null, 'change_points' => null], $rows[1]);
    }

    private function line(Product $product, string $day, string $net, string $cost, bool $voided = false): void
    {
        $this->sale($day, '0', $voided);
        Sale::query()->where('number', $this->number)->firstOrFail()->lines()->create([
            'position' => 1, 'product_id' => $product->id, 'quantity' => '1', 'base_quantity' => '1', 'unit_price' => '1', 'discount_percent' => 0,
            'itbis_rate' => 0, 'discount_amount' => 0, 'net_amount' => $net, 'itbis_amount' => 0, 'total' => $net, 'cost' => $cost,
        ]);
    }

    public function test_a_purchase_is_compared_with_the_margin_expected_when_it_was_bought(): void
    {
        $this->actingAs($this->seller, 'web');
        $general = $this->generalLocation($this->project);
        $product = $this->product($this->project);
        $supplier = Supplier::query()->create(['document_type' => 'rnc', 'document_number' => '131234569', 'name' => 'Agro Import SRL', 'currency' => 'DOP', 'credit_days' => 30]);
        $url = fn (string $path): string => "/api/projects/{$this->project->id}/{$path}";
        $id = $this->postJson($url('purchases'), [
            'purchase_date' => '2026-12-05', 'supplier_id' => $supplier->id, 'kind' => 'container', 'payment_terms' => 'cash', 'currency' => 'DOP',
            'lines' => [['product_id' => $product->id, 'quantity' => '20', 'unit_cost' => '150.0000', 'batch_number' => 'L-1', 'expiry_date' => '2027-12-01', 'location_id' => $general->id]],
        ])->assertCreated()->json('id');
        $this->postJson($url("purchases/{$id}/confirm"))->assertOk();
        // The 25% margin suggested a price of 200; it is sold at 180: 16.67% instead.
        $product->update(['sale_price' => '180.0000']);
        $this->postJson($url('sales'), ['idempotency_key' => 'key-1-abcdefgh', 'payment_type' => 'cash', 'lines' => [['product_id' => $product->id, 'quantity' => '5']]])->assertCreated();

        $indicator = app(PurchaseVsExpected::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertCount(1, $rows);
        $this->assertSame('16.67', $rows[0]['margin']);
        $this->assertSame('25.00', $rows[0]['expected_margin']);
        $this->assertSame('-8.33', $rows[0]['gap_points']);
        $this->assertSame('-8.33', $indicator->value($this->period()));
    }

    public function test_purchases_that_sold_nothing_are_not_compared(): void
    {
        $this->assertSame('0.00', app(PurchaseVsExpected::class)->value($this->period()));
        $this->assertSame([], app(PurchaseVsExpected::class)->detail($this->period())['rows']);
    }

    public function test_another_project_does_not_see_these_figures(): void
    {
        $this->sale('2026-12-05', '900');
        app(CurrentProject::class)->set(Project::factory()->create());

        $this->assertSame('0.00', app(NetProfit::class)->value($this->period()));
    }
}
