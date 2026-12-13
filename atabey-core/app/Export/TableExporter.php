<?php

namespace App\Export;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writes a {@see Table} to an Excel or PDF file, on the spot and without queues (ADR 0009). The
 * file is sent as a download named after the report and the day it was made.
 */
class TableExporter
{
    public const FORMATS = ['xlsx', 'pdf'];

    private const XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function download(Table $table, string $format): Response
    {
        [$bytes, $type] = $format === 'pdf' ? [$this->pdf($table), 'application/pdf'] : [$this->xlsx($table), self::XLSX_TYPE];
        $name = Str::slug($table->title).'-'.now(config('app.timezone'))->toDateString().'.'.$format;

        return response($bytes, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** The bytes of the Excel workbook. */
    public function xlsx(Table $table): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        // Excel limits sheet names to 31 characters and a few symbols.
        $sheet->setTitle(Str::limit(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $table->title) ?? 'Report', 31, ''));

        $sheet->setCellValue('A1', $table->title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $line = 2;
        foreach ($table->filters as $filter) {
            $sheet->setCellValue("A{$line}", $filter['label'].': '.$filter['value']);
            $line++;
        }

        $header = $line + 1;
        foreach ($table->columns as $i => $column) {
            $sheet->setCellValueExplicit([$i + 1, $header], $column['label'], DataType::TYPE_STRING);
        }
        $last = max(count($table->columns), 1);
        $range = [1, $header, $last, $header];
        $sheet->getStyle($range)->getFont()->setBold(true);
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8EEF4');

        foreach ($table->rows as $r => $row) {
            foreach ($table->columns as $i => $column) {
                $value = $row[$column['key']] ?? null;
                $cell = [$i + 1, $header + 1 + $r];
                if ($value === null || $value === '') {
                    continue;
                }
                if (($column['type'] ?? 'text') === 'number' && is_numeric($value)) {
                    $sheet->setCellValueExplicit($cell, (float) $value, DataType::TYPE_NUMERIC);
                    $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                } else {
                    // Always as text, so a formula typed into a name can never run.
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                }
            }
        }

        foreach (range(1, $last) as $i) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }
        $sheet->freezePane('A'.($header + 1));

        $stream = fopen('php://memory', 'w+');
        if ($stream === false) {
            throw new \RuntimeException('Cannot open memory stream.');
        }
        (new Xlsx($book))->save($stream);
        rewind($stream);
        $bytes = (string) stream_get_contents($stream);
        fclose($stream);
        $book->disconnectWorksheets();

        return $bytes;
    }

    /** The bytes of the PDF, in landscape letter paper. */
    public function pdf(Table $table): string
    {
        $options = new Options;
        // Nothing is fetched from outside and fonts are cached where the app may write.
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $cache = storage_path('app/dompdf');
        if (! is_dir($cache)) {
            mkdir($cache, 0775, true);
        }
        $options->set('fontDir', $cache);
        $options->set('fontCache', $cache);
        $options->set('tempDir', $cache);

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('exports.table', ['table' => $table, 'date' => now(config('app.timezone'))->toDateString()])->render(), 'UTF-8');
        $pdf->setPaper('letter', 'landscape');
        $pdf->render();

        return (string) $pdf->output();
    }
}
