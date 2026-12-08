<?php

namespace Tests\Feature\Import;

use App\Models\Batch;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;
use ZipArchive;

/** Importing the planilla of purchases through the API (ATB-5.10). */
class PlanillaImportTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private string $warehouse;

    private string $location;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->project = Project::factory()->create();
        $general = $this->generalLocation($this->project);
        $this->location = $general->name;
        $this->warehouse = app(CurrentProject::class)->runAs($this->project, fn () => $general->warehouse()->firstOrFail()->name);
        $this->actingAs($this->userAs(ProjectRole::Admin), 'web');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function userAs(ProjectRole $role): User
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);

        return $user;
    }

    /**
     * An .xlsx with the given sheets, each a list of rows keyed by column label (all as text).
     *
     * @param  array<string, list<array<string, string>>>  $sheets
     */
    private function planilla(array $sheets): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->files[] = $path;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $names = '';
        $rels = '';
        $n = 0;
        foreach ($sheets as $name => $rows) {
            $n++;
            $names .= '<sheet name="'.htmlspecialchars($name).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
            $rels .= '<Relationship Id="rId'.$n.'" Target="worksheets/sheet'.$n.'.xml"/>';
            $zip->addFromString("xl/worksheets/sheet{$n}.xml", $this->sheetXml($rows));
        }
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$names.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
        $zip->close();

        return new UploadedFile($path, 'planilla.xlsx', null, null, true);
    }

    /** @param  list<array<string, string>>  $rows */
    private function sheetXml(array $rows): string
    {
        $cell = fn (int $col, int $row, string $text): string => '<c r="'.chr(65 + $col).$row.'" t="inlineStr"><is><t>'.htmlspecialchars($text).'</t></is></c>';
        $xml = '';
        if ($rows !== []) {
            $headers = array_keys($rows[0]);
            $xml .= '<row r="1">'.implode('', array_map(fn ($i, $h) => $cell($i, 1, $h), array_keys($headers), $headers)).'</row>';
            foreach ($rows as $r => $row) {
                $xml .= '<row r="'.($r + 2).'">'.implode('', array_map(fn ($i, $h) => $cell($i, $r + 2, $row[$h]), array_keys($headers), $headers)).'</row>';
            }
        }

        return '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>';
    }

    /** @return array<string, list<array<string, string>>> */
    private function sheets(string $location = ''): array
    {
        return [
            'Proveedores' => [[
                'Proveedor (nombre o razón social)' => 'Agroinsumos SRL', 'Tipo de documento' => 'RNC',
                'RNC / Cédula' => '131234569', 'Moneda usual' => 'RD$', 'Días de crédito' => '30',
            ]],
            'Productos' => [[
                'Código' => 'FER-001', 'Nombre' => 'Abono granulado', 'Categoría' => 'Abono orgánico',
                'Unidad base' => 'Saco', 'Peso por unidad base (kg)' => '25', 'Aplica ITBIS' => 'No',
                'Controla vencimiento' => 'Sí', 'Stock mínimo (unidad base)' => '20',
            ]],
            'Compras' => [[
                'ID compra' => 'C-0001', 'Fecha de la factura' => '2026-12-01', 'Fecha de recepción' => '2026-12-02',
                'Proveedor' => 'Agroinsumos SRL', 'Tipo (lote o contenedor)' => 'Lote', 'No. factura proveedor' => 'F-100',
                'Moneda' => 'RD$', 'Contado o crédito' => 'Contado', 'Método de prorrateo' => 'Cantidad',
            ]],
            'Líneas de compra' => [[
                'ID compra' => 'C-0001', 'Código producto' => 'FER-001', 'Presentación' => 'Pallet',
                'Factor (unidades base por presentación)' => '40', 'Cantidad (en la presentación)' => '10',
                'Costo unitario por presentación, sin ITBIS (moneda de la compra)' => '300', 'Lote' => 'L1',
                'Fecha de vencimiento' => '2028-05-31', 'Almacén' => $this->warehouse, 'Localización' => $location ?: $this->location,
            ]],
            'Gastos de compra' => [],
        ];
    }

    /**
     * @param  array<string, list<array<string, string>>>  $sheets
     * @return TestResponse<Response>
     */
    private function import(array $sheets, bool $simulate): TestResponse
    {
        return $this->post("/api/projects/{$this->project->id}/import/planilla", [
            'file' => $this->planilla($sheets), 'simulate' => $simulate ? '1' : '0',
        ], ['Accept' => 'application/json']);
    }

    /** @return array<string, int> */
    private function totals(): array
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => [
            'suppliers' => Supplier::query()->count(), 'products' => Product::query()->count(),
            'purchases' => Purchase::query()->count(), 'batches' => Batch::query()->count(),
            'entries' => JournalEntry::query()->count(),
        ]);
    }

    public function test_a_simulation_reports_what_would_happen_and_saves_nothing(): void
    {
        $before = $this->totals();

        $this->import($this->sheets(), simulate: true)->assertOk()
            ->assertJsonPath('simulated', true)->assertJsonPath('saved', false)
            ->assertJsonPath('counts.suppliers.created', 1)->assertJsonPath('counts.products.created', 1)
            ->assertJsonPath('counts.purchases.created', 1)->assertJsonPath('problems', []);

        $this->assertSame($before, $this->totals());
    }

    public function test_a_real_import_creates_the_catalog_and_receives_the_purchase_into_stock(): void
    {
        $this->import($this->sheets(), simulate: false)->assertOk()
            ->assertJsonPath('saved', true)->assertJsonPath('counts.purchases.created', 1);

        $totals = $this->totals();
        $this->assertSame(1, $totals['purchases']);
        $this->assertSame(1, $totals['batches']);
        $this->assertGreaterThan(0, $totals['entries']);

        app(CurrentProject::class)->runAs($this->project, function (): void {
            $purchase = Purchase::query()->with('lines')->firstOrFail();
            $this->assertSame('confirmed', $purchase->status->value);
            $this->assertSame('F-100', $purchase->supplier_invoice);
            // 10 pallets of 40 sacks: the pallet was made on the way.
            $this->assertSame('Pallet', $purchase->lines->first()->packaging->name);
        });
    }

    public function test_importing_the_same_file_twice_does_not_buy_everything_twice(): void
    {
        $this->import($this->sheets(), simulate: false)->assertOk();
        $after = $this->totals();

        $this->import($this->sheets(), simulate: false)->assertOk()
            ->assertJsonPath('counts.purchases.existing', 1)->assertJsonPath('counts.purchases.created', 0)
            ->assertJsonPath('counts.suppliers.existing', 1)->assertJsonPath('counts.products.existing', 1);

        $this->assertSame($after, $this->totals());
    }

    public function test_one_problem_anywhere_saves_nothing_and_names_the_sheet_and_row(): void
    {
        $before = $this->totals();

        $response = $this->import($this->sheets(location: 'Nowhere'), simulate: false)->assertOk()
            ->assertJsonPath('saved', false)->assertJsonPath('problems.0.sheet', 'Líneas de compra')
            ->assertJsonPath('problems.0.row', 2);

        $this->assertStringContainsString('Nowhere', $response->json('problems.0.message'));
        $this->assertSame($before, $this->totals());
    }

    public function test_a_supplier_without_a_tax_id_is_reported(): void
    {
        $sheets = $this->sheets();
        $sheets['Proveedores'][0]['Tipo de documento'] = 'Extranjero';

        $this->import($sheets, simulate: true)->assertOk()
            ->assertJsonPath('problems.0.sheet', 'Proveedores')->assertJsonPath('problems.0.row', 2);
    }

    public function test_the_purchase_rules_apply_to_what_is_imported(): void
    {
        $sheets = $this->sheets();
        $sheets['Compras'][0]['Fecha de la factura'] = '2999-01-01';

        $this->import($sheets, simulate: true)->assertOk()
            ->assertJsonPath('problems.0.sheet', 'Compras')->assertJsonPath('saved', false);
    }

    public function test_only_an_admin_imports(): void
    {
        $this->actingAs($this->userAs(ProjectRole::Operator), 'web');

        $this->import($this->sheets(), simulate: true)->assertForbidden();
    }

    public function test_a_file_that_is_not_a_spreadsheet_is_refused(): void
    {
        $this->post("/api/projects/{$this->project->id}/import/planilla", [
            'file' => UploadedFile::fake()->create('notes.txt', 1, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->files[] = $path;
        file_put_contents($path, 'not a zip');
        $this->post("/api/projects/{$this->project->id}/import/planilla", [
            'file' => new UploadedFile($path, 'planilla.xlsx', null, null, true),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_it_is_closed_to_outsiders(): void
    {
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/projects/{$this->project->id}/import/planilla")->assertUnauthorized();
    }
}
