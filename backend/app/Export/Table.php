<?php

namespace App\Export;

/**
 * A report or list ready to be written to a file (ATB-12.7): a title, the filters that were applied,
 * the columns and the rows. Cells are plain strings, so amounts keep the exact decimals the API
 * shows; a column of type `number` is written as a number in Excel so it can be summed there.
 */
final readonly class Table
{
    /**
     * @param  list<array{label: string, value: string}>  $filters  What the user asked for, shown under the title.
     * @param  list<array{key: string, label: string, type?: 'text'|'number'}>  $columns
     * @param  list<array<string, string|null>>  $rows  Each row is keyed by the column keys.
     */
    public function __construct(
        public string $title,
        public array $filters,
        public array $columns,
        public array $rows,
    ) {}
}
