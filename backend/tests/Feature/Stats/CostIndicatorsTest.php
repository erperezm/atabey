<?php

namespace Tests\Feature\Stats;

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
use App\Stats\Indicators\CostIncrease;
use App\Stats\Indicators\DollarEffect;
use App\Stats\Indicators\FreightPerUnit;
use App\Stats\Indicators\ImportCostShare;
use App\Stats\Indicators\ShrinkageShare;
use App\Stats\Period;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The cost indicators of the dashboard (ATB-14.9), on known data. Today is 2026-12-20, the period the 30 days up to it. */
class CostIndicatorsTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));
        $this->project = Project::factory()->create();
        $this->generalLocation($this->project);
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

    private function supplier(string $name): Supplier
    {
        return Supplier::query()->create(['document_type' => 'rnc', 'document_number' => (string) (131000000 + ++$this->number), 'name' => $name, 'currency' => 'DOP', 'credit_days' => 30]);
    }

    /**
     * A confirmed purchase of one line, with the expenses added to it.
     *
     * @param  list<string>  $expenses  Amounts in pesos
     */
    private function purchase(Supplier $supplier, Product $product, string $day, string $quantity, string $unitCost, array $expenses, string $kind = 'container', ?string $origin = null, string $rate = '1', string $status = 'confirmed'): int
    {
        $id = DB::table('purchases')->insertGetId([
            'project_id' => $this->project->id, 'status' => $status, 'number' => ++$this->number, 'purchase_date' => $day, 'supplier_id' => $supplier->id, 'kind' => $kind,
            'payment_terms' => 'cash', 'origin' => $origin, 'currency' => $rate === '1' ? 'DOP' : 'USD', 'exchange_rate' => $rate, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('purchase_lines')->insert([
            'project_id' => $this->project->id, 'purchase_id' => $id, 'position' => 1, 'product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => $unitCost,
            'location_id' => $this->generalLocation($this->project)->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $category = ExpenseCategory::query()->firstOrCreate(['name' => 'Freight']);
        foreach ($expenses as $i => $amount) {
            DB::table('purchase_expenses')->insert([
                'project_id' => $this->project->id, 'purchase_id' => $id, 'position' => $i + 1, 'expense_category_id' => $category->id, 'description' => 'x',
                'currency' => 'DOP', 'exchange_rate' => '1', 'amount' => $amount, 'amount_dop' => $amount, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    public function test_import_cost_is_a_percent_of_the_goods_of_each_container(): void
    {
        $supplier = $this->supplier('Agro Import');
        $product = $this->product($this->project);
        $this->purchase($supplier, $product, '2026-12-01', '100', '10', ['100', '50']);                  // Goods 1000, import cost 150: 15%.
        $this->purchase($supplier, $product, '2026-12-05', '10', '10', ['100'], 'container', null, '60'); // 10 USD-ish at rate 60: goods 6000, cost 100.
        $this->purchase($supplier, $product, '2026-12-06', '100', '10', ['999'], 'batch');                // Not a container.
        $this->purchase($supplier, $product, '2026-12-07', '100', '10', ['999'], 'container', null, '1', 'draft'); // Not confirmed.
        $this->purchase($supplier, $product, '2026-10-01', '100', '10', ['999']);                         // Outside the period.

        $indicator = app(ImportCostShare::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('3.57', $indicator->value($this->period())); // 250 of 7000.
        $this->assertCount(2, $rows);
        $this->assertSame(['goods' => '1000.00', 'import_cost' => '150.00', 'share' => '15.00'], ['goods' => $rows[0]['goods'], 'import_cost' => $rows[0]['import_cost'], 'share' => $rows[0]['share']]);
        $this->assertSame('6000.00', $rows[1]['goods']);
    }

    public function test_freight_per_unit_and_per_kilo_by_supplier_and_origin(): void
    {
        $heavy = $this->product($this->project, 'HEAVY');
        $heavy->update(['weight_per_unit' => '2']);
        $light = $this->product($this->project, 'LIGHT'); // No weight.
        $china = $this->supplier('China Co');
        $local = $this->supplier('Local SRL');
        $this->purchase($china, $heavy, '2026-12-01', '100', '10', ['300', '100'], 'container', 'China'); // 400 over 100 units and 200 kg.
        $this->purchase($china, $heavy, '2026-12-02', '100', '10', ['200'], 'container', 'China');        // 600 over 200 units and 400 kg.
        $this->purchase($local, $light, '2026-12-03', '50', '10', ['100'], 'batch');                        // 2 per unit; weight unknown.
        $this->purchase($local, $light, '2026-12-04', '50', '10', [], 'batch');                             // Nothing added.

        $indicator = app(FreightPerUnit::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('2.80', $indicator->value($this->period())); // 700 over 250 units.
        $this->assertSame(['China Co', 'China', '600.00', '200.000', '3.00', '400.000', '1.50'], array_values($rows[0]));
        $this->assertSame(['Local SRL', null, '100.00', '50.000', '2.00', '0.000', null], array_values($rows[1]));
    }

    public function test_shrinkage_is_a_percent_of_sales_by_reason_warehouse_and_location(): void
    {
        $general = $this->generalLocation($this->project);
        $batch = $this->batch($this->project, $this->product($this->project));
        $lost = ShrinkageReason::query()->firstOrCreate(['name' => 'Lost']);
        $broken = ShrinkageReason::query()->firstOrCreate(['name' => 'Broken']);
        foreach ([[$lost, '60', '2026-12-05 09:00:00', null], [$lost, '20', '2026-12-06 09:00:00', null], [$broken, '10', '2026-12-07 09:00:00', null],
            [$broken, '999', '2026-12-08 09:00:00', now()], [$lost, '999', '2026-09-08 09:00:00', null]] as [$reason, $cost, $at, $voided]) {
            DB::table('shrinkages')->insert([
                'project_id' => $this->project->id, 'batch_id' => $batch->id, 'location_id' => $general->id, 'shrinkage_reason_id' => $reason->id, 'quantity' => '1',
                'unit_cost' => $cost, 'total_cost' => $cost, 'voided_at' => $voided, 'created_at' => $at, 'updated_at' => $at,
            ]);
        }
        $seller = User::factory()->create();
        app(Members::class)->add($this->project, $seller, ProjectRole::Operator);
        Sale::query()->create([
            'number' => 1, 'idempotency_key' => 'k1', 'seller_id' => $seller->id, 'warehouse_id' => $general->warehouse_id, 'sold_on' => '2026-12-01', 'payment_type' => 'cash',
            'subtotal' => '1000', 'discount_total' => '0', 'itbis_total' => '0', 'total' => '1000', 'cost_total' => '0', 'profit_total' => '0',
        ]);

        $indicator = app(ShrinkageShare::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('9.00', $indicator->value($this->period())); // 90 of 1000.
        $this->assertCount(2, $rows);
        $this->assertSame(['reason' => 'Lost', 'cost' => '80.00', 'share' => '8.00'], ['reason' => $rows[0]['reason'], 'cost' => $rows[0]['cost'], 'share' => $rows[0]['share']]);
        $this->assertSame($general->name, $rows[0]['location']);
    }

    public function test_shrinkage_without_sales_has_no_percent(): void
    {
        $this->assertSame('0.00', app(ShrinkageShare::class)->value($this->period()));
    }

    public function test_cost_increase_compares_the_latest_cost_with_three_and_six_months_ago(): void
    {
        $risen = $this->product($this->project, 'RISEN');
        $steady = $this->product($this->project, 'STEADY');
        $new = $this->product($this->project, 'NEW');
        foreach ([['2026-05-01', $risen, '80'], ['2026-09-10', $risen, '100'], ['2026-12-10', $risen, '120'], // 80 (6 months ago) -> 100 (3 months ago) -> 120.
            ['2026-05-01', $steady, '50'], ['2026-12-10', $steady, '50'], ['2026-12-12', $new, '10']] as [$day, $product, $cost]) {
            Carbon::setTestNow(Carbon::parse("{$day} 09:00:00", config('app.timezone')));
            $this->batch($this->project, $product, null, 'B'.++$this->number)->update(['unit_cost' => $cost]);
        }
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));

        $indicator = app(CostIncrease::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('1', $indicator->value($this->period()));
        $this->assertCount(2, $rows); // The new product has nothing older.
        $this->assertSame(['product' => 'Product RISEN', 'cost_now' => '120.00', 'cost_3_months' => '100.00', 'change_3_months' => '20.00', 'cost_6_months' => '80.00', 'change_6_months' => '50.00'], $rows[0]);
        $this->assertSame('0.00', $rows[1]['change_3_months']);
    }

    public function test_the_dollar_effect_adds_the_exchange_differences_of_dollar_payments(): void
    {
        $agro = $this->supplier('Agro Import');
        $flete = $this->supplier('Fletes');
        $payable = DB::table('payables')->insertGetId([
            'project_id' => $this->project->id, 'source_type' => 'purchase', 'source_id' => 1, 'supplier_id' => $agro->id, 'issued_on' => '2026-11-01', 'due_date' => '2026-12-01',
            'currency' => 'USD', 'amount' => '1000', 'amount_paid' => '0', 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[$agro, 'USD', '2026-12-05', '100', '250', null], [$agro, 'USD', '2026-12-06', '50', '-40', null], [$flete, 'USD', '2026-12-07', '10', '-300', null],
            [$agro, 'DOP', '2026-12-08', '999', '999', null], [$agro, 'USD', '2026-10-05', '999', '999', null], [$agro, 'USD', '2026-12-09', '999', '999', now()]] as [$supplier, $currency, $day, $paid, $difference, $voided]) {
            $payment = DB::table('supplier_payments')->insertGetId([
                'project_id' => $this->project->id, 'number' => ++$this->number, 'supplier_id' => $supplier->id, 'paid_on' => $day, 'method' => 'transfer', 'currency' => $currency,
                'exchange_rate' => '60', 'amount' => $paid, 'amount_dop' => $paid, 'voided_at' => $voided, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('supplier_payment_allocations')->insert([
                'project_id' => $this->project->id, 'supplier_payment_id' => $payment, 'payable_id' => $payable, 'applied' => $paid, 'paid' => $paid,
                'exchange_difference' => $difference, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $indicator = app(DollarEffect::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('-90.00', $indicator->value($this->period())); // 250 - 40 - 300.
        $this->assertSame(['supplier' => 'Fletes', 'paid_usd' => '10.00', 'difference' => '-300.00'], $rows[0]);
        $this->assertSame(['supplier' => 'Agro Import', 'paid_usd' => '150.00', 'difference' => '210.00'], $rows[1]);
    }

    public function test_another_project_does_not_see_these_figures(): void
    {
        $this->purchase($this->supplier('Agro'), $this->product($this->project), '2026-12-01', '100', '10', ['100']);
        app(CurrentProject::class)->set(Project::factory()->create());

        $this->assertSame('0.00', app(ImportCostShare::class)->value($this->period()));
        $this->assertSame([], app(FreightPerUnit::class)->detail($this->period())['rows']);
    }
}
