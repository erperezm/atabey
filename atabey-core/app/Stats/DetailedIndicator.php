<?php

namespace App\Stats;

/**
 * An indicator whose number comes from a list the user can open, such as one line per product
 * (ATB-14.3). The card shows {@see Indicator::value()}; "details" shows the rows behind it.
 */
interface DetailedIndicator extends Indicator
{
    /**
     * The rows behind the value, with the columns to show. A column is `key` plus its `format`
     * (`text`, `money`, `number`, `percent` or `date`); its heading is `dashboard.columns.<key>` in the app.
     *
     * @return array{columns: list<array{key: string, format: string}>, rows: list<array<string, mixed>>}
     */
    public function detail(Period $period): array;
}
