<?php

namespace Tests\Feature\Sales;

use App\Models\Batch;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockBalance;
use App\Stock\StockLedger;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Pricing a sale before it is processed (ATB-13.5). */
class SalePreviewTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private Location $general;

    /** Expires first, costs 10. */
    private Batch $early;

    /** Expires later, costs 12. */
    private Batch $late;

    private int $keyCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['itbis_rate' => '18', 'prices_include_itbis' => false]);
        $this->general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->update(['sale_price' => '100.0000']));
        $this->early = $this->batch($this->project, $this->product, now()->addMonths(2)->toDateString(), 'EARLY');
        $this->late = $this->batch($this->project, $this->product, now()->addMonths(8)->toDateString(), 'LATE');
        app(CurrentProject::class)->runAs($this->project, fn () => $this->late->update(['unit_cost' => '12.0000']));
        $this->stock($this->early, '5');
        $this->stock($this->late, '20');
    }

    private function stock(Batch $batch, string $quantity, ?Location $location = null): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->receive($batch, $location ?? $this->general, $quantity));
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $path = '/sales'): string
    {
        return "/api/projects/{$this->project->id}{$path}";
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sale(array $line = [], array $overrides = []): array
    {
        return array_merge([
            'idempotency_key' => 'key-'.++$this->keyCounter.'-abcdefgh',
            'payment_type' => 'cash',
            'lines' => [array_merge(['product_id' => $this->product->id, 'quantity' => '2'], $line)],
        ], $overrides);
    }

    public function test_the_preview_prices_the_lines_without_saving_anything(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url('/sales/preview'), ['lines' => [
            ['product_id' => $this->product->id, 'quantity' => '2'],
            ['product_id' => $this->product->id, 'quantity' => '1', 'discount_percent' => '10'],
        ]])->assertOk()
            ->assertJsonPath('lines.0.net', '200.00')
            ->assertJsonPath('lines.0.itbis', '36.00')
            ->assertJsonPath('lines.0.total', '236.00')
            ->assertJsonPath('lines.1.discount', '10.00')
            ->assertJsonPath('lines.1.total', '106.20')
            ->assertJsonPath('subtotal', '290.00')
            ->assertJsonPath('discount_total', '10.00')
            ->assertJsonPath('itbis_total', '52.20')
            ->assertJsonPath('total', '342.20');

        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => Sale::query()->count()));
        $this->assertSame('5.000', app(CurrentProject::class)->runAs($this->project, fn () => (string) StockBalance::query()->where('batch_id', $this->early->id)->sum('quantity')));
    }

    public function test_an_empty_invoice_comes_to_nothing(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url('/sales/preview'), ['lines' => []])->assertOk()->assertJsonPath('total', '0');
    }

    public function test_a_product_without_a_price_asks_for_one(): void
    {
        $this->as(ProjectRole::Operator);
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->update(['sale_price' => null]));

        $this->postJson($this->url('/sales/preview'), ['lines' => [['product_id' => $this->product->id, 'quantity' => '1']]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.unit_price');
        $this->postJson($this->url('/sales/preview'), ['lines' => [['product_id' => $this->product->id, 'quantity' => '1', 'unit_price' => '50']]])
            ->assertOk()->assertJsonPath('lines.0.net', '50.00');
    }

    public function test_viewers_cannot_price_and_other_projects_are_isolated(): void
    {
        $this->as(ProjectRole::Viewer);
        $this->postJson($this->url('/sales/preview'), ['lines' => []])->assertForbidden();
        $this->assertProjectIsolated('POST', '/api/projects/{project}/sales/preview', ['lines' => []]);
    }
}
