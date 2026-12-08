<?php

namespace Tests\Feature\Sales;

use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Sales\InvoicePdf;
use App\Stock\StockLedger;
use Dompdf\Dompdf;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The full-page PDF of an invoice, made on the server with dompdf (ATB-13.7). */
class InvoicePdfTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['name' => 'Cibao Agro', 'tax_id' => '131234569', 'address' => 'Calle 1, Santiago']);
        $general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        app(CurrentProject::class)->runAs($this->project, function () use ($general): void {
            $this->product->update(['sale_price' => '100.0000']);
            $batch = $this->batch($this->project, $this->product, now()->addMonths(6)->toDateString());
            app(StockLedger::class)->receive($batch, $general, '10');
        });
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, ProjectRole::Admin);
        $this->actingAs($user, 'web');
    }

    /** The PDF engine comes from composer.lock; a machine that has not installed it skips these. */
    private function requireDompdf(): void
    {
        if (! class_exists(Dompdf::class)) {
            $this->markTestSkipped('dompdf is not installed here; CI installs it from composer.lock.');
        }
    }

    private function sell(): int
    {
        return (int) $this->postJson("/api/projects/{$this->project->id}/sales", [
            'idempotency_key' => 'pdf-key-abcdefgh', 'payment_type' => 'cash',
            'lines' => [['product_id' => $this->product->id, 'quantity' => '2']],
        ])->assertCreated()->json('id');
    }

    public function test_the_page_has_the_project_the_customer_the_lines_and_the_totals(): void
    {
        $id = $this->sell();
        $sale = Sale::query()->findOrFail($id);

        $html = app(InvoicePdf::class)->html($sale);

        $this->assertStringContainsString('Cibao Agro', $html);
        $this->assertStringContainsString('RNC 131234569', $html);
        $this->assertStringContainsString('INV-000001', $html);
        $this->assertStringContainsString('Product FUN-001', $html);
        $this->assertStringContainsString('Walk-in customer', $html);
        $this->assertStringContainsString('236.00', $html); // 2 x 100 + 18% ITBIS
    }

    public function test_it_serves_the_invoice_as_a_pdf(): void
    {
        $this->requireDompdf();
        $id = $this->sell();

        $response = $this->get("/api/projects/{$this->project->id}/sales/{$id}/pdf")->assertOk();

        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('INV-000001.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_a_voided_invoice_still_has_its_pdf(): void
    {
        $this->requireDompdf();
        $id = $this->sell();
        $this->postJson("/api/projects/{$this->project->id}/sales/{$id}/void", ['reason' => 'Entered twice'])->assertOk();

        $this->get("/api/projects/{$this->project->id}/sales/{$id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_an_invoice_of_another_project_cannot_be_reached(): void
    {
        $id = $this->sell();
        $other = Project::factory()->create();

        $this->getJson("/api/projects/{$other->id}/sales/{$id}/pdf")->assertForbidden();
    }

    public function test_it_is_closed_to_outsiders(): void
    {
        $id = $this->sell();
        $this->app['auth']->forgetGuards();

        $this->getJson("/api/projects/{$this->project->id}/sales/{$id}/pdf")->assertUnauthorized();
    }
}
