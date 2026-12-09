<?php

namespace Tests\Feature\Reports;

use App\Models\Batch;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\ShrinkageReason;
use App\Models\Supplier;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** What each purchase earned and what the stock is worth (ATB-12.1, ATB-12.2). */
class CostReportsTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private Location $general;

    private Supplier $supplier;

    private int $keyCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['itbis_rate' => '18', 'prices_include_itbis' => false]);
        $this->general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        $this->supplier = app(CurrentProject::class)->runAs($this->project, function (): Supplier {
            $this->product->update(['sale_price' => '200.0000']);

            return Supplier::query()->create([
                'document_type' => 'rnc', 'document_number' => '131234569', 'name' => 'Agro Import SRL', 'currency' => 'DOP', 'credit_days' => 30,
            ]);
        });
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

    /** A confirmed purchase of 20 units at 150.00; returns its id. */
    private function purchase(string $date = '2026-12-05'): int
    {
        $id = $this->postJson($this->url('purchases'), [
            'purchase_date' => $date, 'supplier_id' => $this->supplier->id, 'kind' => 'container', 'payment_terms' => 'cash', 'currency' => 'DOP',
            'lines' => [[
                'product_id' => $this->product->id, 'quantity' => '20', 'unit_cost' => '150.0000',
                'batch_number' => 'L-'.++$this->keyCounter, 'expiry_date' => '2027-12-01', 'location_id' => $this->general->id,
            ]],
        ])->assertCreated()->json('id');
        $this->postJson($this->url("purchases/{$id}/confirm"))->assertOk();

        return $id;
    }

    private function sell(string $quantity): int
    {
        return $this->postJson($this->url('sales'), [
            'idempotency_key' => 'key-'.++$this->keyCounter.'-abcdefgh', 'payment_type' => 'cash',
            'lines' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
        ])->assertCreated()->json('id');
    }

    public function test_a_purchase_shows_what_was_invested_sold_earned_left_and_lost(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->purchase();
        $this->sell('5');
        $reason = app(CurrentProject::class)->runAs($this->project, fn () => ShrinkageReason::query()->where('name', 'Expired')->firstOrFail()->id);
        $this->postJson($this->url('stock/shrinkages'), [
            'batch_id' => $this->batchIdOf(), 'location_id' => $this->general->id, 'shrinkage_reason_id' => $reason, 'quantity' => '2',
        ])->assertCreated();

        $this->getJson($this->url('reports/purchase-profitability'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.purchase.id', $id)
            ->assertJsonPath('data.0.purchase.supplier', 'Agro Import SRL')
            ->assertJsonPath('data.0.received_quantity', '20.000')
            ->assertJsonPath('data.0.invested', '3000.00')
            ->assertJsonPath('data.0.sold_quantity', '5.000')
            ->assertJsonPath('data.0.sales', '1000.00')
            ->assertJsonPath('data.0.cost_of_sales', '750.00')
            ->assertJsonPath('data.0.profit', '250.00')
            ->assertJsonPath('data.0.margin', '25.00')
            ->assertJsonPath('data.0.stock_quantity', '13.000')
            ->assertJsonPath('data.0.stock_value', '1950.00')
            ->assertJsonPath('data.0.lost_quantity', '2.000')
            ->assertJsonPath('data.0.lost_cost', '300.00')
            ->assertJsonPath('data.0.batches.0.profit', '250.00');
    }

    public function test_a_product_shows_what_it_sold_and_earned(): void
    {
        $this->as(ProjectRole::Admin);
        $this->purchase();
        $this->sell('5');
        $this->sell('3');

        $this->getJson($this->url('reports/product-profitability'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product.id', $this->product->id)
            ->assertJsonPath('data.0.sold_quantity', '8.000')
            ->assertJsonPath('data.0.sales', '1600.00')
            ->assertJsonPath('data.0.cost', '1200.00')
            ->assertJsonPath('data.0.profit', '400.00')
            ->assertJsonPath('data.0.margin', '25.00');
    }

    public function test_product_profitability_leaves_out_voided_sales_and_filters_by_date_and_category(): void
    {
        $this->as(ProjectRole::Admin);
        $this->purchase();
        $voided = $this->sell('5');
        $this->postJson($this->url("sales/{$voided}/void"), ['reason' => 'Returned'])->assertOk();
        $this->sell('2');

        $this->getJson($this->url('reports/product-profitability'))->assertJsonPath('data.0.sold_quantity', '2.000');
        $this->getJson($this->url('reports/product-profitability?from=2999-01-01'))->assertJsonCount(0, 'data');
        $categoryId = app(CurrentProject::class)->runAs($this->project, fn () => $this->product->category_id);
        $this->getJson($this->url('reports/product-profitability?category_id='.$categoryId))->assertJsonCount(1, 'data');
        $this->getJson($this->url('reports/product-profitability?from=2026-12-02&to=2026-12-01'))->assertUnprocessable();
    }

    public function test_product_profitability_needs_the_report_permission(): void
    {
        $this->as(ProjectRole::Operator);
        $this->getJson($this->url('reports/product-profitability'))->assertForbidden();
    }

    public function test_sales_are_grouped_by_period_and_compared_with_the_one_before(): void
    {
        $this->as(ProjectRole::Admin);
        $this->purchase();
        $this->sell('5');
        $this->sell('3');
        $today = now(config('app.timezone'))->toDateString();
        $month = now(config('app.timezone'))->startOfMonth()->toDateString();

        $this->getJson($this->url('reports/sales-by-period?granularity=day&preset=last_7_days'))->assertOk()
            ->assertJsonPath('granularity', 'day')
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.period', $today)
            ->assertJsonPath('rows.0.sales', '1600.00')
            ->assertJsonPath('rows.0.cost', '1200.00')
            ->assertJsonPath('rows.0.profit', '400.00')
            ->assertJsonPath('rows.0.margin', '25.00')
            ->assertJsonPath('total.sales', '1600.00')
            ->assertJsonPath('previous.sales', '0.00')
            ->assertJsonPath('previous.margin', null);

        $this->getJson($this->url('reports/sales-by-period?granularity=month&preset=this_month'))->assertOk()
            ->assertJsonPath('rows.0.period', $month);
        $this->getJson($this->url('reports/sales-by-period?granularity=week&preset=this_month'))->assertOk()
            ->assertJsonPath('rows.0.period', now(config('app.timezone'))->startOfWeek()->toDateString());
        $this->getJson($this->url('reports/sales-by-period?granularity=year&preset=this_year'))->assertOk()
            ->assertJsonPath('rows.0.period', now(config('app.timezone'))->startOfYear()->toDateString());
    }

    public function test_sales_by_period_leaves_out_voided_sales_and_checks_its_input(): void
    {
        $this->as(ProjectRole::Admin);
        $this->purchase();
        $voided = $this->sell('5');
        $this->postJson($this->url("sales/{$voided}/void"), ['reason' => 'Returned'])->assertOk();

        $this->getJson($this->url('reports/sales-by-period'))->assertOk()->assertJsonCount(0, 'rows')->assertJsonPath('total.sales', '0.00');
        $this->getJson($this->url('reports/sales-by-period?granularity=hour'))->assertUnprocessable();
        $this->getJson($this->url('reports/sales-by-period?preset=nope'))->assertUnprocessable();
    }

    public function test_sales_by_period_needs_the_report_permission(): void
    {
        $this->as(ProjectRole::Operator);
        $this->getJson($this->url('reports/sales-by-period'))->assertForbidden();
    }

    public function test_voided_sales_and_shrinkage_count_for_nothing(): void
    {
        $this->as(ProjectRole::Admin);
        $this->purchase();
        $sale = $this->sell('5');
        $this->postJson($this->url("sales/{$sale}/void"), ['reason' => 'Returned'])->assertOk();

        $this->getJson($this->url('reports/purchase-profitability'))->assertOk()
            ->assertJsonPath('data.0.sold_quantity', '0.000')
            ->assertJsonPath('data.0.sales', '0.00')
            ->assertJsonPath('data.0.margin', null)
            ->assertJsonPath('data.0.stock_quantity', '20.000');
    }

    public function test_drafts_and_voided_purchases_are_left_out_and_dates_filter(): void
    {
        $this->as(ProjectRole::Admin);
        $this->purchase('2026-11-01');
        $later = $this->purchase('2026-12-05');
        $voided = $this->purchase('2026-12-06');
        $this->postJson($this->url("purchases/{$voided}/void"), ['reason' => 'Duplicate'])->assertOk();

        $this->getJson($this->url('reports/purchase-profitability'))->assertJsonCount(2, 'data');
        $this->getJson($this->url('reports/purchase-profitability?from=2026-12-01'))->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.purchase.id', $later);
        $this->getJson($this->url("reports/purchase-profitability?purchase_id={$later}"))->assertJsonCount(1, 'data');
        $this->getJson($this->url('reports/purchase-profitability?from=2026-12-10&to=2026-12-01'))->assertUnprocessable();
    }

    public function test_the_valuation_prices_stock_per_warehouse_and_counts_what_is_in_transit(): void
    {
        $this->as(ProjectRole::Admin);
        $this->purchase();
        $annex = $this->warehouseNamed($this->project, 'Annex');
        $this->postJson($this->url('stock/shipments'), [
            'batch_id' => $this->batchIdOf(), 'from_location_id' => $this->general->id, 'to_warehouse_id' => $annex->id, 'quantity' => '5',
        ])->assertCreated();

        $response = $this->getJson($this->url('reports/inventory-valuation'))->assertOk()
            ->assertJsonPath('total', '3000.00')
            ->assertJsonCount(2, 'rows');
        $values = [];
        foreach ($response->json('warehouses') as $warehouse) {
            $values[$warehouse['name']] = [$warehouse['value'], $warehouse['in_transit']];
        }
        $this->assertSame(['2250.00', '0.00'], $values[$this->general->warehouse->name]);
        $this->assertSame(['750.00', '750.00'], $values['Annex']);
        $transit = [];
        foreach ($response->json('rows') as $row) {
            if ($row['in_transit']) {
                $transit = $row;
            }
        }
        $this->assertSame('5.000', $transit['quantity']);
        $this->assertSame('150.0000', $transit['unit_cost']);

        $this->getJson($this->url("reports/inventory-valuation?warehouse_id={$annex->id}"))->assertJsonPath('total', '750.00')->assertJsonCount(1, 'rows');
        $this->getJson($this->url("reports/inventory-valuation?product_id={$this->product->id}"))->assertJsonPath('total', '3000.00');
    }

    private function batchIdOf(): int
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Batch::query()->where('product_id', $this->product->id)->firstOrFail()->id);
    }

    public function test_only_admins_read_the_cost_reports(): void
    {
        $this->as(ProjectRole::Operator);
        $this->getJson($this->url('reports/purchase-profitability'))->assertForbidden();
        $this->getJson($this->url('reports/inventory-valuation'))->assertForbidden();
    }

    public function test_the_reports_are_isolated_by_project(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/reports/purchase-profitability');
        $this->assertProjectIsolated('GET', '/api/projects/{project}/reports/inventory-valuation');
    }
}
