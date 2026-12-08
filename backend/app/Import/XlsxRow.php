<?php

namespace App\Import;

/** One row of a sheet: where it is, and its values by the label of their column (ATB-5.10). */
final readonly class XlsxRow
{
    /**
     * @param  int  $number  The row number in the sheet, as Excel shows it
     * @param  array<string, string>  $values  Only the cells that have something in them
     */
    public function __construct(public int $number, public array $values) {}

    public function get(string $column): ?string
    {
        return $this->values[$column] ?? null;
    }
}
