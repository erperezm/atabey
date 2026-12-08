<?php

namespace Tests\Feature\Stock;

use App\Models\Batch;
use App\Models\Location;
use App\Models\Product;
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

/** Every movement of a product with the balance after it (ATB-7.7). */
class StockKardexTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private Batch $batch;

    private Location $general;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        $this->batch = $this->batch($this->project, $this->product);
        app(CurrentProject::class)->runAs($this->project, function (): void {
            $ledger = app(StockLedger::class);
            $ledger->receive($this->batch, $this->general, '50');
            $ledger->issue($this->batch, $this->general, '8');
            $ledger->move($this->batch, $this->general, MovementType::Shrinkage, '-2');
        });
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $query = ''): string
    {
        return "/api/projects/{$this->project->id}/stock/products/{$this->product->id}/kardex{$query}";
    }

    public function test_it_lists_the_movements_newest_first_with_the_running_balance(): void
    {
        $json = $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk()->assertJsonPath('meta.total', 3)->json();

        $this->assertSame(['shrinkage', 'issue', 'receipt'], array_column($json['data'], 'type'));
        $this->assertSame(['-2.000', '-8.000', '50.000'], array_column($json['data'], 'quantity'));
        $this->assertSame(['40.000', '42.000', '50.000'], array_column($json['data'], 'balance'));
    }

    public function test_a_later_page_keeps_the_balance_of_everything_before_it(): void
    {
        $json = $this->as(ProjectRole::Viewer)->getJson($this->url('?per_page=1&page=3'))->assertOk()->json();

        $this->assertSame('receipt', $json['data'][0]['type']);
        $this->assertSame('50.000', $json['data'][0]['balance']);
        $json = $this->getJson($this->url('?per_page=1&page=2'))->json();
        $this->assertSame('42.000', $json['data'][0]['balance']);
    }

    public function test_it_can_follow_one_warehouse_and_ignores_other_products(): void
    {
        $annex = $this->warehouseNamed($this->project, 'Annex');
        $annexGeneral = app(CurrentProject::class)->runAs($this->project, fn () => Location::query()->where('warehouse_id', $annex->id)->firstOrFail());
        $other = $this->batch($this->project, $this->product($this->project, 'OTH-1'), null, 'X');
        app(CurrentProject::class)->runAs($this->project, function () use ($annexGeneral, $other): void {
            app(StockLedger::class)->receive($this->batch, $annexGeneral, '5');
            app(StockLedger::class)->receive($other, $this->general, '99');
        });

        $this->as(ProjectRole::Viewer);
        $this->getJson($this->url())->assertOk()->assertJsonPath('meta.total', 4)->assertJsonPath('data.0.balance', '45.000');
        $this->getJson($this->url("?warehouse_id={$annex->id}"))->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.balance', '5.000')->assertJsonPath('data.0.location.warehouse', 'Annex');
    }

    public function test_nothing_leaks_between_projects(): void
    {
        $this->assertProjectIsolated('GET', "/api/projects/{project}/stock/products/{$this->product->id}/kardex");
    }
}
