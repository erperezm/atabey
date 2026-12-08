<?php

namespace Tests\Feature\Stock;

use App\Models\Batch;
use App\Models\Location;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\MovementType;
use App\Stock\StockLedger;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Batches expired or about to expire, with stock (ATB-7.5). */
class StockExpiryTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Location $general;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['expiry_warning_days' => 30]);
        $this->general = $this->generalLocation($this->project);
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function stocked(string $number, ?string $expiry, string $quantity = '5', ?Location $location = null): void
    {
        $product = $this->product($this->project, 'P-'.$number);
        $batch = $this->batch($this->project, $product, $expiry, $number);
        app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->receive($batch, $location ?? $this->general, $quantity));
    }

    private function url(string $query = ''): string
    {
        return "/api/projects/{$this->project->id}/stock/expiry{$query}";
    }

    public function test_it_lists_expired_and_soon_to_expire_batches_soonest_first(): void
    {
        $this->stocked('OLD', now()->subDays(3)->toDateString());
        $this->stocked('SOON', now()->addDays(10)->toDateString());
        $this->stocked('EDGE', now()->addDays(30)->toDateString());
        $this->stocked('FAR', now()->addDays(31)->toDateString());
        $this->stocked('NONE', null);

        $json = $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk()
            ->assertJsonPath('warning_days', 30)->assertJsonPath('expired_count', 1)->assertJsonPath('expiring_count', 2)
            ->json();

        $this->assertSame(['OLD', 'SOON', 'EDGE'], array_column(array_column($json['data'], 'batch'), 'batch_number'));
        $this->assertSame(['expired', 'expiring', 'expiring'], array_column($json['data'], 'status'));
        $this->assertSame([-3, 10, 30], array_column($json['data'], 'days_left'));
    }

    public function test_a_batch_with_no_stock_left_is_not_listed(): void
    {
        $this->stocked('GONE', now()->subDay()->toDateString(), '5');
        app(CurrentProject::class)->runAs($this->project, function (): void {
            $batch = Batch::query()->where('batch_number', 'GONE')->firstOrFail();
            app(StockLedger::class)->move($batch, $this->general, MovementType::Shrinkage, '-5');
        });

        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk()->assertJsonPath('expired_count', 0)->assertJsonCount(0, 'data');
    }

    public function test_the_warning_period_is_the_one_of_the_project(): void
    {
        $this->project->forceFill(['expiry_warning_days' => 5])->save();
        $this->stocked('SOON', now()->addDays(10)->toDateString());

        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk()->assertJsonPath('expiring_count', 0);
    }

    public function test_it_can_be_narrowed_to_one_warehouse_and_shows_where_each_batch_is(): void
    {
        $annex = $this->warehouseNamed($this->project, 'Annex');
        $annexGeneral = app(CurrentProject::class)->runAs($this->project, fn () => Location::query()->where('warehouse_id', $annex->id)->firstOrFail());
        $this->stocked('MAIN', now()->addDays(2)->toDateString());
        $this->stocked('ANNEX', now()->addDays(2)->toDateString(), '7', $annexGeneral);

        $this->as(ProjectRole::Viewer);
        $this->getJson($this->url())->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($this->url("?warehouse_id={$annex->id}"))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.batch.batch_number', 'ANNEX')
            ->assertJsonPath('data.0.quantity', '7.000')->assertJsonPath('data.0.locations.0.warehouse', 'Annex');
    }

    public function test_nothing_leaks_between_projects(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/stock/expiry');
    }
}
