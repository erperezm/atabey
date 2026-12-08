<?php

namespace App\Import;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads the sheets of an .xlsx file into plain rows (ATB-5.10), without any library: an .xlsx is a
 * zip of XML files. Only what an import needs is read: the text and the numbers of the cells (for
 * a formula, the value Excel saved with it) and the dates, which Excel stores as numbers with a
 * date format. Nothing is ever executed, and the file is refused when it unzips to too much.
 */
final class XlsxReader
{
    /** An .xlsx that unzips to more than this is refused (a zip bomb, or not a spreadsheet to import). */
    private const MAX_UNZIPPED_BYTES = 50_000_000;

    /** Excel number formats that show a date, by their built-in id. */
    private const BUILTIN_DATE_FORMATS = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];

    /**
     * @return array<string, list<XlsxRow>> The rows of every sheet by sheet name, each keyed by its column header
     *
     * @throws RuntimeException When the file is not a readable .xlsx
     */
    public function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The file is not a valid .xlsx.');
        }

        try {
            $this->assertSmallEnough($zip);
            $workbook = $this->xml($zip, 'xl/workbook.xml');
            $targets = $this->sheetTargets($zip, $workbook);
            $strings = $this->sharedStrings($zip);
            $dateStyles = $this->dateStyles($zip);
            $date1904 = isset($workbook->workbookPr) && in_array((string) $workbook->workbookPr['date1904'], ['1', 'true'], true);

            $sheets = [];
            foreach ($targets as $name => $target) {
                $sheets[$name] = $this->rows($this->xml($zip, $target), $strings, $dateStyles, $date1904);
            }

            return $sheets;
        } finally {
            $zip->close();
        }
    }

    private function assertSmallEnough(ZipArchive $zip): void
    {
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        if ($total > self::MAX_UNZIPPED_BYTES) {
            throw new RuntimeException('The file is too large to import.');
        }
    }

    private function xml(ZipArchive $zip, string $name): SimpleXMLElement
    {
        $content = $zip->getFromName($name);
        if ($content === false) {
            throw new RuntimeException("The file is not a valid .xlsx: {$name} is missing.");
        }
        // No network and no entity expansion: the file comes from a user.
        $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        if ($xml === false) {
            throw new RuntimeException("The file is not a valid .xlsx: {$name} is not readable.");
        }

        return $xml;
    }

    /**
     * @return array<string, string> Sheet name => path of its XML inside the zip
     */
    private function sheetTargets(ZipArchive $zip, SimpleXMLElement $workbook): array
    {
        $relations = [];
        foreach ($this->xml($zip, 'xl/_rels/workbook.xml.rels')->Relationship as $relation) {
            $relations[(string) $relation['Id']] = ltrim((string) $relation['Target'], '/');
        }

        $targets = [];
        foreach ($workbook->sheets->sheet ?? [] as $sheet) {
            $id = (string) $sheet->attributes('r', true)['id'];
            $target = $relations[$id] ?? null;
            if ($target !== null) {
                $targets[(string) $sheet['name']] = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return $targets;
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $strings = [];
        foreach ($this->xml($zip, 'xl/sharedStrings.xml')->si as $item) {
            $strings[] = $this->text($item);
        }

        return $strings;
    }

    /** The text of a string item: plain, or the pieces of rich text joined. */
    private function text(SimpleXMLElement $item): string
    {
        if (isset($item->t)) {
            return (string) $item->t;
        }

        $text = '';
        foreach ($item->r ?? [] as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    /**
     * The cell styles (by their position) that show a date.
     *
     * @return array<int, true>
     */
    private function dateStyles(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/styles.xml') === false) {
            return [];
        }
        $styles = $this->xml($zip, 'xl/styles.xml');

        $custom = [];
        foreach ($styles->numFmts->numFmt ?? [] as $format) {
            $custom[(int) $format['numFmtId']] = (string) $format['formatCode'];
        }

        $dates = [];
        $position = 0;
        foreach ($styles->cellXfs->xf ?? [] as $xf) {
            $id = (int) $xf['numFmtId'];
            if (in_array($id, self::BUILTIN_DATE_FORMATS, true) || (isset($custom[$id]) && $this->looksLikeDate($custom[$id]))) {
                $dates[$position] = true;
            }
            $position++;
        }

        return $dates;
    }

    /** A custom format shows a date when it has day, month or year letters outside quotes and brackets. */
    private function looksLikeDate(string $code): bool
    {
        $code = (string) preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', $code);

        return preg_match('/[dmy]/i', $code) === 1;
    }

    /**
     * @param  list<string>  $strings
     * @param  array<int, true>  $dateStyles
     * @return list<XlsxRow>
     */
    private function rows(SimpleXMLElement $sheet, array $strings, array $dateStyles, bool $date1904): array
    {
        $grid = [];
        foreach ($sheet->sheetData->row ?? [] as $row) {
            foreach ($row->c as $cell) {
                $value = $this->value($cell, $strings, $dateStyles, $date1904);
                if ($value !== null && $value !== '') {
                    [$column, $number] = $this->position((string) $cell['r']);
                    $grid[$number][$column] = $value;
                }
            }
        }
        if ($grid === []) {
            return [];
        }

        ksort($grid);
        $headerRow = array_key_first($grid);
        $headers = [];
        foreach ($grid[$headerRow] as $column => $title) {
            // The labels mark the required columns with a trailing star: it is not part of the name.
            $headers[$column] = trim((string) preg_replace('/\s*\*\s*$/', '', $title));
        }

        $rows = [];
        foreach ($grid as $number => $cells) {
            if ($number === $headerRow) {
                continue;
            }
            $values = [];
            foreach ($headers as $column => $title) {
                if (isset($cells[$column])) {
                    $values[$title] = $cells[$column];
                }
            }
            if ($values !== []) {
                $rows[] = new XlsxRow($number, $values);
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $strings
     * @param  array<int, true>  $dateStyles
     */
    private function value(SimpleXMLElement $cell, array $strings, array $dateStyles, bool $date1904): ?string
    {
        $type = (string) $cell['t'];
        if ($type === 'inlineStr') {
            return trim($this->text($cell->is));
        }
        if (! isset($cell->v)) {
            return null;
        }

        $raw = (string) $cell->v;

        return match ($type) {
            's' => trim($strings[(int) $raw] ?? ''),
            'b' => $raw === '1' ? '1' : '0',
            // A formula that failed (#N/A, #REF!...) has no value to import.
            'e' => null,
            'str' => trim($raw),
            default => isset($dateStyles[(int) $cell['s']]) && is_numeric($raw) ? $this->date((float) $raw, $date1904) : $raw,
        };
    }

    /** Excel counts days from 1900-01-01 (and wrongly has a 29 February 1900), or from 1904-01-01. */
    private function date(float $serial, bool $date1904): string
    {
        $days = (int) floor($serial);
        $epoch = $date1904 ? '1904-01-01' : ($days >= 61 ? '1899-12-30' : '1899-12-31');

        return date('Y-m-d', (int) strtotime("{$epoch} +{$days} days"));
    }

    /**
     * @return array{string, int} The column letters and the row number of a cell reference such as `AB12`
     */
    private function position(string $reference): array
    {
        preg_match('/^([A-Z]+)(\d+)$/', $reference, $match);

        return [$match[1] ?? '', (int) ($match[2] ?? 0)];
    }
}
