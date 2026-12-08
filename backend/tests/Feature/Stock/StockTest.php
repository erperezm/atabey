<?php

namespace Tests\Feature\Stock;

use App\Models\Batch;
use App\Models\Location;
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

/** Reading stock: summary per product, batches with expiry, permissions and isolation (ATB-7.2). */
class StockTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        Carbon::setTestNow('2026-12-08');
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

    private function url(string $suffix = ''): string
    {
        return "/api/projects/{$this->project->id}/stock{$suffix}";
    }

    private function receive(Batch $batch, Location $location, string $quantity): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->receive($batch, $location, $quantity));
    }

    public function test_the_summary_lists_products_with_stock_and_their_total_per_warehouse(): void
    {
        $fungicide = $this->product($this->project, 'FUN-001', '10');
        $soap = $this->product($this->project, 'SOA-001');
        $this->product($this->project, 'EMP-001'); // never received
        $general = $this->generalLocation($this->project);
        $annex = app(CurrentProject::class)->runAs($this->project, fn () => $this->warehouseNamed($this->project, 'Annex')->locations()->first());
        $b1 = $this->batch($this->project, $fungicide, '2027-03-01', 'A');
        $b2 = $this->batch($this->project, $fungicide, '2027-01-15', 'B');
        $this->receive($b1, $general, '4');
        $this->receive($b2, $annex, '3.5');
        $this->receive($this->batch($this->project, $soap), $general, '20');
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.product.code', 'FUN-001')
            ->assertJsonPath('data.0.quantity', '7.500')
            ->assertJsonPath('data.0.low', true) // 7.5 is under the minimum of 10
            ->assertJsonPath('data.0.next_expiry', '2027-01-15')
            ->assertJsonCount(2, 'data.0.warehouses')
            ->assertJsonPath('data.0.warehouses.0.warehouse', 'Annex')
            ->assertJsonPath('data.0.warehouses.0.quantity', '3.500')
            ->assertJsonPath('data.0.warehouses.1.warehouse', 'Main warehouse')
            ->assertJsonPath('data.1.product.code', 'SOA-001')
            ->assertJsonPath('data.1.low', false);
    }

    public function test_it_can_be_narrowed_to_one_warehouse_and_searched(): void
    {
        $fungicide = $this->product($this->project, 'FUN-001');
        $soap = $this->product($this->project, 'SOA-001');
        $general = $this->generalLocation($this->project);
        $annexWarehouse = app(CurrentProject::class)->runAs($this->project, fn () => $this->warehouseNamed($this->project, 'Annex'));
        $annex = app(CurrentProject::class)->runAs($this->project, fn () => $annexWarehouse->locations()->first());
        $this->receive($this->batch($this->project, $fungicide), $general, '4');
        $this->receive($this->batch($this->project, $fungicide, number: 'B'), $annex, '1');
        $this->receive($this->batch($this->project, $soap), $general, '9');
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url("?warehouse_id={$annexWarehouse->id}"))->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.quantity', '1.000')
            // The minimum is judged on the whole project, so the other warehouse still counts.
            ->assertJsonPath('data.0.warehouses.0.quantity', '1.000');
        $this->getJson($this->url('?q=SOA'))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.product.code', 'SOA-001');
        $this->getJson($this->url('?warehouse_id=999999'))->assertJsonValidationErrors('warehouse_id');
    }

    public function test_a_product_shows_its_batches_soonest_expiry_first_with_their_locations(): void
    {
        $product = $this->product($this->project);
        $general = $this->generalLocation($this->project);
        $annex = app(CurrentProject::class)->runAs($this->project, fn () => $this->warehouseNamed($this->project, 'Annex')->locations()->first());
        $late = $this->batch($this->project, $product, '2027-06-01', 'LATE');
        $soon = $this->batch($this->project, $product, '2026-12-01', 'OLD');
        $none = $this->batch($this->project, $product, null, 'NOEXP');
        $empty = $this->batch($this->project, $product, '2027-01-01', 'EMPTY');
        $this->receive($late, $general, '5');
        $this->receive($soon, $general, '2');
        $this->receive($soon, $annex, '1');
        $this->receive($none, $general, '7');
        $this->as(ProjectRole::Viewer);

        $response = $this->getJson($this->url("/products/{$product->id}"))->assertOk()
            ->assertJsonPath('product.code', 'FUN-001')
            ->assertJsonCount(3, 'batches')
            ->assertJsonPath('batches.0.batch_number', 'OLD')
            ->assertJsonPath('batches.0.expired', true)
            ->assertJsonPath('batches.0.quantity', '3.000')
            ->assertJsonCount(2, 'batches.0.locations')
            ->assertJsonPath('batches.1.batch_number', 'LATE')->assertJsonPath('batches.1.expired', false)
            ->assertJsonPath('batches.2.batch_number', 'NOEXP')->assertJsonPath('batches.2.expiry_date', null);
        $this->assertNotContains($empty->id, array_column($response->json('batches'), 'id'));
    }

    public function test_every_member_reads_and_outsiders_are_closed_out(): void
    {
        $product = $this->product($this->project);
        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk();
        $this->as(ProjectRole::Operator)->getJson($this->url("/products/{$product->id}"))->assertOk();

        $this->assertProjectIsolated('GET', '/api/projects/{project}/stock');
    }

    public function test_another_projects_product_cannot_be_read(): void
    {
        $other = Project::factory()->create();
        $foreign = $this->product($other);
        $this->as(ProjectRole::Admin)->getJson($this->url("/products/{$foreign->id}"))->assertNotFound();
    }

    public function test_a_place_with_stock_is_neither_deleted_nor_switched_off(): void
    {
        $batch = $this->batch($this->project, $this->product($this->project));
        $warehouse = app(CurrentProject::class)->runAs($this->project, fn () => $this->warehouseNamed($this->project, 'Annex'));
        $location = app(CurrentProject::class)->runAs($this->project, fn () => $warehouse->locations()->create(['name' => 'Aisle 1'])->refresh());
        $this->receive($batch, $location, '3');
        $this->as(ProjectRole::Admin);
        $base = "/api/projects/{$this->project->id}";

        $this->patchJson("{$base}/locations/{$location->id}", ['name' => 'Aisle 1', 'active' => false])->assertStatus(409);
        $this->deleteJson("{$base}/locations/{$location->id}")->assertStatus(409);
        $this->patchJson("{$base}/warehouses/{$warehouse->id}", ['name' => 'Annex', 'active' => false])->assertStatus(409)
            ->assertJsonPath('message', 'This warehouse still holds stock. Move it out first.');
        $this->deleteJson("{$base}/warehouses/{$warehouse->id}")->assertStatus(409);

        // Renaming is fine, and once it is empty the place can be switched off.
        $this->patchJson("{$base}/warehouses/{$warehouse->id}", ['name' => 'Annex 2'])->assertOk();
        app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->issue($batch, $location, '3'));
        $this->patchJson("{$base}/warehouses/{$warehouse->id}", ['name' => 'Annex 2', 'active' => false])->assertOk();
    }
}
