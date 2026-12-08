<?php

namespace Tests\Feature\Sales;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\Location;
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

/** What a printed invoice needs besides the lines (ATB-13.7). */
class SaleDocumentTest extends TestCase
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

    public function test_the_invoice_carries_who_sells_and_who_buys(): void
    {
        $this->project->update(['tax_id' => '131234569', 'address' => 'Calle 1, Santiago']);
        $customer = app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->create([
            'document_type' => 'rnc', 'document_number' => '101010101', 'name' => 'Colmado Rosa', 'preferred_channels' => [], 'credit_days' => 0,
        ]));
        $this->as(ProjectRole::Operator);

        $id = $this->postJson($this->url('/sales'), [
            'idempotency_key' => 'key-1-abcdefgh', 'payment_type' => 'cash', 'customer_id' => $customer->id,
            'lines' => [['product_id' => $this->product->id, 'quantity' => '1']],
        ])->assertCreated()
            ->assertJsonPath('issuer.tax_id', '131234569')
            ->assertJsonPath('customer_document', '101010101')
            ->json('id');

        $this->getJson($this->url("/sales/{$id}"))->assertOk()
            ->assertJsonPath('issuer.name', $this->project->name)
            ->assertJsonPath('issuer.address', 'Calle 1, Santiago')
            ->assertJsonPath('customer.name', 'Colmado Rosa');
        // The list stays light.
        $this->getJson($this->url('/sales'))->assertJsonMissingPath('data.0.issuer');
    }
}
