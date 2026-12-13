<?php

namespace App\Stats\Indicators;

use App\Stats\DetailedIndicator;
use App\Stats\Period;

/**
 * Base of the indicators that are a summary of a list of rows (ATB-14.3): the subclass works out
 * the rows once, and this class gives both the number of the card and the rows of "details".
 */
abstract class RowsIndicator implements DetailedIndicator
{
    /**
     * @return array{value: string, rows: list<array<string, mixed>>}
     */
    abstract protected function compute(Period $period): array;

    /**
     * @return list<array{key: string, format: string}>
     */
    abstract protected function columns(): array;

    public function value(Period $period): string
    {
        return $this->compute($period)['value'];
    }

    public function detail(Period $period): array
    {
        return ['columns' => $this->columns(), 'rows' => $this->compute($period)['rows']];
    }
}
