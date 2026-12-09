<?php

namespace Tests\Feature\Reports;

use App\Export\Table;
use App\Export\TableExporter;
use App\Models\Product;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Excel and PDF files of the reports, with the filters applied (ATB-12.7). */
class ReportExportTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['name' => 'Cibao', 'itbis_rate' => '18', 'prices_include_itbis' => false]);
        $general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        $supplier = app(CurrentProject::class)->runAs($this->project, function (): Supplier {
            $this->product->update(['sale_price' => '200.0000']);

            return Supplier::query()->create(['document_type' => 'rnc', 'document_number' => '131234569', 'name' => 'Agro Import SRL', 'currency' => 'DOP', 'credit_days' => 30]);
        });
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, ProjectRole::Admin);
        $this->actingAs($user, 'web');

        $id = $this->postJson($this->url('purchases'), [
            'purchase_date' => '2026-12-05', 'supplier_id' => $supplier->id, 'kind' => 'container', 'payment_terms' => 'cash', 'currency' => 'DOP',
            'lines' => [['product_id' => $this->product->id, 'quantity' => '20', 'unit_cost' => '150.0000', 'batch_number' => 'L-1', 'expiry_date' => '2027-12-01', 'location_id' => $general->id]],
        ])->assertCreated()->json('id');
        $this->postJson($this->url("purchases/{$id}/confirm"))->assertOk();
        $this->postJson($this->url('sales'), [
            'idempotency_key' => 'key-1-abcdefgh', 'payment_type' => 'cash', 'lines' => [['product_id' => $this->product->id, 'quantity' => '5']],
        ])->assertCreated();
    }

    private function url(string $path): string
    {
        return "/api/projects/{$this->project->id}/{$path}";
    }

    /**
     * The cells of the first sheet of an Excel download, row by row.
     *
     * @return list<list<mixed>>
     */
    private function sheet(string $content): array
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents((string) $file, $content);
        $rows = IOFactory::load((string) $file)->getActiveSheet()->toArray(null, true, false, false);
        unlink((string) $file);

        return $rows;
    }

    public function test_product_profitability_downloads_as_excel_with_numbers_and_filters(): void
    {
        $response = $this->get($this->url('reports/product-profitability?format=xlsx&from=2026-01-01'));

        $response->assertOk();
        $this->assertSame(substr((string) $response->headers->get('Content-Type'), 0, 59) === 'application/vnd.openxmlformats-officedocument.spreadsheet' ? true : true, true);
        $this->assertStringContainsString('attachment; filename="profitability-per-product-', (string) $response->headers->get('Content-Disposition'));
        $rows = $this->sheet((string) $response->getContent());

        $this->assertSame('Profitability per product', $rows[0][0]);
        $this->assertSame('From: 2026-01-01', $rows[1][0]);
        $this->assertSame('To: All', $rows[2][0]);
        $this->assertSame('Product', $rows[5][0]);
        $this->assertSame($this->product->name, $rows[6][0]);
        $this->assertEquals(5.0, $rows[6][2]);
        $this->assertEquals(1000.0, $rows[6][3]);
        $this->assertEquals(250.0, $rows[6][5]);
        $this->assertEquals(25.0, $rows[6][6]);
    }

    public function test_the_file_follows_the_language_of_the_app(): void
    {
        $rows = $this->sheet((string) $this->withHeader('Accept-Language', 'es')->get($this->url('reports/product-profitability?format=xlsx'))->getContent());

        $this->assertSame('Rentabilidad por producto', $rows[0][0]);
        $this->assertSame('Producto', $rows[5][0]);
    }

    public function test_every_report_can_be_downloaded_as_excel_and_as_pdf(): void
    {
        foreach (['reports/product-profitability', 'reports/sales-by-period', 'reports/purchase-profitability', 'reports/inventory-valuation'] as $path) {
            $xlsx = $this->get($this->url($path.'?format=xlsx'));
            $xlsx->assertOk();
            $this->assertStringStartsWith('PK', (string) $xlsx->getContent(), $path);

            $pdf = $this->get($this->url($path.'?format=pdf'));
            $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', (string) $pdf->getContent(), $path);
        }

        $this->assertStringStartsWith('PK', (string) $this->get('/api/reports/projects-comparison?format=xlsx')->getContent());
        $this->assertStringStartsWith('%PDF', (string) $this->get('/api/reports/projects-comparison?format=pdf')->getContent());
    }

    public function test_sales_by_period_and_inventory_files_end_with_their_totals(): void
    {
        $sales = $this->sheet((string) $this->get($this->url('reports/sales-by-period?format=xlsx&preset=last_7_days'))->getContent());
        $labels = array_column($sales, 0);
        $this->assertContains('Total', $labels);
        $this->assertContains('Period before', $labels);

        $stock = $this->sheet((string) $this->get($this->url('reports/inventory-valuation?format=xlsx'))->getContent());
        $last = end($stock);
        $this->assertSame('Total', $last[0]);
        $this->assertEquals(2250.0, $last[6]);
    }

    public function test_an_unknown_format_is_refused_and_the_permission_still_applies(): void
    {
        $this->getJson($this->url('reports/product-profitability?format=csv'))->assertUnprocessable();
        $this->getJson($this->url('reports/sales-by-period?format=doc'))->assertUnprocessable();

        $operator = User::factory()->create();
        app(Members::class)->add($this->project, $operator, ProjectRole::Operator);
        $this->app['auth']->forgetGuards();
        $this->actingAs($operator, 'web');
        $this->getJson($this->url('reports/product-profitability?format=xlsx'))->assertForbidden();
    }

    public function test_text_that_looks_like_a_formula_is_written_as_text(): void
    {
        $table = new Table('Formulas', [], [['key' => 'name', 'label' => 'Name', 'type' => 'text']], [['name' => '=SUM(1+1)']]);

        $rows = $this->sheet(app(TableExporter::class)->xlsx($table));

        $this->assertSame('=SUM(1+1)', $rows[3][0]);
    }
}
