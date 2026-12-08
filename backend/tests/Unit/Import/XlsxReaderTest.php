<?php

namespace Tests\Unit\Import;

use App\Import\XlsxReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

/** Reading an .xlsx into rows by column label, with dates, formulas and rich text (ATB-5.10). */
class XlsxReaderTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /**
     * Writes a small workbook: the sheet "Compras" with strings, numbers, a date, a formula with its
     * saved value, rich text and an inline string; and an empty second sheet.
     */
    private function workbook(string $workbookPr = ''): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->files[] = $path;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'.$workbookPr.'<sheets><sheet name="Compras" sheetId="1" r:id="rId1"/><sheet name="Vacía" sheetId="2" r:id="rId2"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Target="/xl/worksheets/sheet2.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>ID compra *</t></si><si><t>Fecha *</t></si><si><t>Monto</t></si><si><t>Notas</t></si><si><t>Total</t></si><si><t>C-0001</t></si><si><r><t>Abono </t></r><r><t>orgánico</t></r></si></sst>');
        $zip->addFromString('xl/styles.xml', '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts><cellXfs count="3"><xf numFmtId="0"/><xf numFmtId="14"/><xf numFmtId="164"/></cellXfs></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c><c r="F1" t="s"><v>4</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>5</v></c><c r="B2" s="1"><v>46000</v></c><c r="C2"><v>1250.5</v></c><c r="D2" t="s"><v>6</v></c><c r="F2"><f>C2*2</f><v>2501</v></c></row>'
            .'<row r="3"/>'
            .'<row r="4"><c r="A4" t="inlineStr"><is><t> C-0002 </t></is></c><c r="B4" s="2"><v>46001</v></c><c r="F4" t="e"><v>#N/A</v></c></row>'
            .'</sheetData></worksheet>');
        $zip->addFromString('xl/worksheets/sheet2.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData/></worksheet>');
        $zip->close();

        return $path;
    }

    public function test_it_reads_each_sheet_into_rows_keyed_by_column_label_without_the_required_star(): void
    {
        $sheets = (new XlsxReader)->read($this->workbook());

        $this->assertSame(['Compras', 'Vacía'], array_keys($sheets));
        $this->assertSame([], $sheets['Vacía']);
        $this->assertCount(2, $sheets['Compras']);
        $this->assertSame(2, $sheets['Compras'][0]->number);
        $this->assertSame('C-0001', $sheets['Compras'][0]->get('ID compra'));
        $this->assertSame('1250.5', $sheets['Compras'][0]->get('Monto'));
        $this->assertSame('Abono orgánico', $sheets['Compras'][0]->get('Notas'));
    }

    public function test_dates_come_out_as_iso_dates_whatever_their_format(): void
    {
        $rows = (new XlsxReader)->read($this->workbook())['Compras'];

        $this->assertSame('2025-12-09', $rows[0]->get('Fecha')); // serial 46000, built-in format 14
        $this->assertSame('2025-12-10', $rows[1]->get('Fecha')); // serial 46001, custom dd/mm/yyyy
    }

    public function test_a_formula_gives_its_saved_value_and_a_failed_one_gives_nothing(): void
    {
        $rows = (new XlsxReader)->read($this->workbook())['Compras'];

        $this->assertSame('2501', $rows[0]->get('Total'));
        $this->assertNull($rows[1]->get('Total'));
    }

    public function test_inline_strings_are_trimmed_and_empty_rows_are_skipped(): void
    {
        $rows = (new XlsxReader)->read($this->workbook())['Compras'];

        $this->assertSame('C-0002', $rows[1]->get('ID compra'));
        $this->assertSame(4, $rows[1]->number);
    }

    public function test_the_1904_date_system_is_honoured(): void
    {
        $rows = (new XlsxReader)->read($this->workbook('<workbookPr date1904="1"/>'))['Compras'];

        $this->assertSame('2029-12-10', $rows[0]->get('Fecha')); // the same serial, counted from 1904
    }

    public function test_a_file_that_is_not_an_xlsx_is_refused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bad');
        $this->files[] = $path;
        file_put_contents($path, 'not a zip');

        $this->expectException(RuntimeException::class);
        (new XlsxReader)->read($path);
    }

    public function test_a_zip_without_a_workbook_is_refused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $this->files[] = $path;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('hello.txt', 'hi');
        $zip->close();

        $this->expectException(RuntimeException::class);
        (new XlsxReader)->read($path);
    }
}
