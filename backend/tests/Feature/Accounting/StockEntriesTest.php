<?php

namespace Tests\Feature\Accounting;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\ShrinkageReason;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockLedger;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\ReadsBooks;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The books follow lost and found goods and what the business uses itself (ATB-16.3, ATB-16.5). */
class StockEntriesTest extends TestCase
{
    use BuildsStock;
    use ReadsBooks;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private Batch $lot;

    private Location $general;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['itbis_rate' => '18', 'prices_include_itbis' => false]);
        $this->general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->update(['sale_price' => '100.0000']));
        $this->lot = $this->batch($this->project, $this->product, now()->addMonths(6)->toDateString());
        app(CurrentProject::class)->runAs($this->project, function (): void {
            $this->lot->update(['unit_cost' => '10.0000']);
            app(StockLedger::class)->receive($this->lot, $this->general, '50');
        });
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, ProjectRole::Admin);
        $this->actingAs($user, 'web');
    }

    private function url(string $path): string
    {
        return "/api/projects/{$this->project->id}{$path}";
    }

    private function writeOff(string $quantity = '3'): int
    {
        $reason = app(CurrentProject::class)->runAs($this->project, fn () => ShrinkageReason::query()->firstOrFail());

        return $this->postJson($this->url('/stock/shrinkages'), [
            'batch_id' => $this->lot->id, 'location_id' => $this->general->id,
            'shrinkage_reason_id' => $reason->id, 'quantity' => $quantity,
        ])->assertCreated()->json('id');
    }

    /** @return array<string, mixed> */
    private function countSheet(string $counted): array
    {
        return [
            'warehouse_id' => $this->general->warehouse_id, 'reason' => 'Year-end count',
            'lines' => [['batch_id' => $this->lot->id, 'location_id' => $this->general->id, 'counted' => $counted]],
        ];
    }

    public function test_a_write_off_moves_the_cost_of_the_goods_from_inventory_to_shrinkage(): void
    {
        $id = $this->writeOff('3');

        $this->assertSame(['1301' => '-30.00', '5102' => '30.00'], $this->books());

        $this->postJson($this->url("/stock/shrinkages/{$id}/void"), ['reason' => 'Found them'])->assertOk();
        $this->assertSame([], $this->books());
        $this->assertSame(2, $this->entryCount());
    }

    public function test_a_count_posts_the_net_difference_it_found(): void
    {
        $this->postJson($this->url('/stock/counts'), $this->countSheet('47'))->assertCreated(); // 3 missing

        $this->assertSame(['1301' => '-30.00', '5102' => '30.00'], $this->books());

        $this->postJson($this->url('/stock/counts'), $this->countSheet('52'))->assertCreated(); // 5 more than the system holds

        $this->assertSame(['1301' => '20.00', '5102' => '-20.00'], $this->books());
    }

    public function test_a_count_that_found_nothing_posts_nothing(): void
    {
        $this->postJson($this->url('/stock/counts'), $this->countSheet('50'))->assertCreated();

        $this->assertSame(0, $this->entryCount());
    }

    public function test_what_the_business_takes_for_itself_is_internal_consumption_not_cost_of_sales(): void
    {
        $internal = app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->where('is_internal', true)->firstOrFail());

        $this->postJson($this->url('/sales'), [
            'idempotency_key' => 'internal-use-abcdefgh', 'payment_type' => 'cash', 'customer_id' => $internal->id,
            'lines' => [['product_id' => $this->product->id, 'quantity' => '2', 'discount_percent' => '100']],
        ])->assertCreated()->assertJsonPath('total', '0.00');

        $this->assertSame(['1301' => '-20.00', '5103' => '20.00'], $this->books());
    }
}
