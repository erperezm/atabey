<?php

namespace Tests\Feature\Catalog;

use App\Models\Batch;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockLedger;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Costs, suggested price and profit of a product (ATB-6.1 to ATB-6.3). */
class ProductPricingTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        // Margin of 30% (the default) and ITBIS of 18% kept apart from the price.
        $this->project = Project::factory()->create();
        $this->product = $this->product($this->project);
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
        return "/api/projects/{$this->project->id}/products/{$this->product->id}/pricing{$query}";
    }

    private function stock(string $cost, string $quantity): void
    {
        $batch = app(CurrentProject::class)->runAs($this->project, fn () => Batch::query()->create([
            'product_id' => $this->product->id, 'batch_number' => 'B'.$cost, 'expiry_date' => null, 'unit_cost' => $cost,
        ]));
        app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->receive($batch, $this->generalLocation($this->project), $quantity));
    }

    public function test_it_suggests_a_price_from_the_latest_cost_and_shows_the_average(): void
    {
        $this->stock('10.0000', '10');
        $this->stock('20.0000', '30');

        $this->as(ProjectRole::Operator)->getJson($this->url())->assertOk()
            ->assertJsonPath('cost.latest', '20.0000')
            ->assertJsonPath('cost.average', '17.5000')
            // 20 / (1 - 0.30) = 28.5714; ITBIS on top.
            ->assertJsonPath('suggested.net', '28.5714')->assertJsonPath('suggested.itbis', '5.1429')
            ->assertJsonPath('suggested.final', '33.7143')->assertJsonPath('suggested.published', '28.5714')
            ->assertJsonPath('settings.percent_from', 'project')->assertJsonPath('price', null);
    }

    public function test_the_percent_of_the_product_wins_and_markup_works_too(): void
    {
        $this->stock('20.0000', '5');
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->forceFill(['profit_percent' => '50'])->save());
        $this->project->forceFill(['profit_method' => 'markup'])->save();

        $this->as(ProjectRole::Operator)->getJson($this->url())->assertOk()
            ->assertJsonPath('settings.percent_from', 'product')->assertJsonPath('settings.profit_percent', '50.00')
            ->assertJsonPath('suggested.net', '30.0000');
    }

    public function test_when_prices_include_itbis_the_suggestion_is_published_with_it(): void
    {
        $this->stock('20.0000', '5');
        $this->project->forceFill(['prices_include_itbis' => true])->save();

        $this->as(ProjectRole::Operator)->getJson($this->url())->assertOk()
            ->assertJsonPath('suggested.published', '33.7143')->assertJsonPath('suggested.final', '33.7143')
            ->assertJsonPath('suggested.net', '28.5714');
    }

    public function test_it_shows_the_profit_of_the_saved_price_or_of_one_being_tried(): void
    {
        $this->stock('70.0000', '5');
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->forceFill(['sale_price' => '100'])->save());

        $this->as(ProjectRole::Operator);
        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('price.net', '100.0000')->assertJsonPath('price.final', '118.0000')
            ->assertJsonPath('price.profit.amount', '30.0000')->assertJsonPath('price.profit.margin', '30.00')
            ->assertJsonPath('price.profit.markup', '42.86')->assertJsonPath('price.profit.below_cost', false);

        $this->getJson($this->url('?price=60'))->assertOk()
            ->assertJsonPath('price.profit.below_cost', true)->assertJsonPath('price.profit.amount', '-10.0000');
    }

    public function test_an_exempt_product_has_no_itbis(): void
    {
        $this->stock('10.0000', '5');
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->forceFill(['itbis_applies' => false, 'sale_price' => '20'])->save());

        $this->as(ProjectRole::Operator)->getJson($this->url())->assertOk()
            ->assertJsonPath('price.itbis', '0.0000')->assertJsonPath('price.final', '20.0000');
    }

    public function test_a_product_without_batches_has_no_cost_or_suggestion(): void
    {
        $this->as(ProjectRole::Operator)->getJson($this->url())->assertOk()
            ->assertJsonPath('cost.latest', null)->assertJsonPath('suggested', null);
    }

    public function test_the_price_is_saved_with_the_product_and_visible_to_a_viewer(): void
    {
        $this->as(ProjectRole::Operator);
        $this->patchJson("/api/projects/{$this->project->id}/products/{$this->product->id}", [
            'code' => $this->product->code, 'name' => $this->product->name, 'category_id' => $this->product->category_id,
            'unit_id' => $this->product->unit_id, 'itbis_applies' => true, 'tracks_expiry' => true, 'min_stock' => '0',
            'sale_price' => '125.5',
        ])->assertOk()->assertJsonPath('sale_price', '125.5000');

        $this->as(ProjectRole::Viewer)->getJson("/api/projects/{$this->project->id}/products/{$this->product->id}")
            ->assertOk()->assertJsonPath('sale_price', '125.5000');
    }

    public function test_the_price_cannot_be_negative(): void
    {
        $this->as(ProjectRole::Operator);
        $this->patchJson("/api/projects/{$this->project->id}/products/{$this->product->id}", [
            'code' => $this->product->code, 'name' => $this->product->name, 'category_id' => $this->product->category_id,
            'unit_id' => $this->product->unit_id, 'itbis_applies' => true, 'tracks_expiry' => true, 'min_stock' => '0',
            'sale_price' => '-1',
        ])->assertJsonValidationErrors('sale_price');
        $this->getJson($this->url('?price=-5'))->assertJsonValidationErrors('price');
    }

    public function test_costs_are_for_those_who_may_see_them_and_nothing_leaks_between_projects(): void
    {
        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertForbidden();
        $this->assertProjectIsolated('GET', "/api/projects/{project}/products/{$this->product->id}/pricing");
    }
}
