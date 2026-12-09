<?php

namespace Tests\Feature\Reports;

use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The projects of a user side by side (ATB-12.4). */
class ProjectsComparisonTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $cibao;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cibao = Project::factory()->create(['name' => 'Cibao', 'itbis_rate' => '18', 'prices_include_itbis' => false]);
        $this->user = User::factory()->create();
        app(Members::class)->add($this->cibao, $this->user, ProjectRole::Admin);
    }

    private function sellInCibao(): void
    {
        $general = $this->generalLocation($this->cibao);
        $product = $this->product($this->cibao);
        $supplier = app(CurrentProject::class)->runAs($this->cibao, function () use ($product): Supplier {
            $product->update(['sale_price' => '200.0000']);

            return Supplier::query()->create(['document_type' => 'rnc', 'document_number' => '131234569', 'name' => 'Agro Import SRL', 'currency' => 'DOP', 'credit_days' => 30]);
        });
        $this->actingAs($this->user, 'web');
        $base = "/api/projects/{$this->cibao->id}";
        $id = $this->postJson("$base/purchases", [
            'purchase_date' => '2026-12-05', 'supplier_id' => $supplier->id, 'kind' => 'container', 'payment_terms' => 'cash', 'currency' => 'DOP',
            'lines' => [['product_id' => $product->id, 'quantity' => '20', 'unit_cost' => '150.0000', 'batch_number' => 'L-1', 'expiry_date' => '2027-12-01', 'location_id' => $general->id]],
        ])->assertCreated()->json('id');
        $this->postJson("$base/purchases/{$id}/confirm")->assertOk();
        $this->postJson("$base/sales", [
            'idempotency_key' => 'key-1-abcdefgh', 'payment_type' => 'cash', 'lines' => [['product_id' => $product->id, 'quantity' => '5']],
        ])->assertCreated();
    }

    public function test_it_compares_the_projects_where_the_user_may_see_reports(): void
    {
        $this->sellInCibao();
        $viaje = Project::factory()->create(['name' => 'Azua']);
        app(Members::class)->add($viaje, $this->user, ProjectRole::Admin);
        $operator = Project::factory()->create(['name' => 'Operated']);
        app(Members::class)->add($operator, $this->user, ProjectRole::Operator);
        Project::factory()->create(['name' => 'Foreign']);

        $this->getJson('/api/reports/projects-comparison')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.project.name', 'Azua')
            ->assertJsonPath('data.0.sales', '0.00')
            ->assertJsonPath('data.0.margin', null)
            ->assertJsonPath('data.1.project.name', 'Cibao')
            ->assertJsonPath('data.1.sales', '1000.00')
            ->assertJsonPath('data.1.cost', '750.00')
            ->assertJsonPath('data.1.profit', '250.00')
            ->assertJsonPath('data.1.margin', '25.00')
            ->assertJsonPath('data.1.inventory_value', '2250.00')
            ->assertJsonPath('data.1.receivable', '0.00')
            ->assertJsonPath('data.1.payable', '0.00');
    }

    public function test_the_dates_limit_sales_and_archived_projects_are_left_out(): void
    {
        $this->sellInCibao();

        $this->getJson('/api/reports/projects-comparison?from=2999-01-01')->assertOk()->assertJsonPath('data.0.sales', '0.00');
        $this->getJson('/api/reports/projects-comparison?from=2026-12-02&to=2026-12-01')->assertUnprocessable();

        $this->cibao->forceFill(['archived_at' => now()])->save();
        $this->getJson('/api/reports/projects-comparison')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_it_needs_a_session(): void
    {
        $this->getJson('/api/reports/projects-comparison')->assertUnauthorized();
    }
}
