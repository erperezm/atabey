<?php

namespace App\Stats\Indicators;

use App\Stats\CustomerFigures;
use App\Stats\Period;

/**
 * Indicator 8: customers at risk (ATB-14.4). A projection from history: a customer who has bought
 * on at least three different days and has now gone longer without buying than their usual gap
 * between purchases (first to last purchase over the gaps). The value is how many. Decision it
 * supports: who to call this week.
 */
final class CustomersAtRisk extends RowsIndicator
{
    /** Days with a purchase needed to know what is usual for a customer. */
    private const MIN_PURCHASE_DAYS = 3;

    public function __construct(private readonly CustomerFigures $figures) {}

    public function key(): string
    {
        return 'customers_at_risk';
    }

    public function format(): string
    {
        return 'number';
    }

    public function higherIsBetter(): ?bool
    {
        return false;
    }

    protected function columns(): array
    {
        return [
            ['key' => 'customer', 'format' => 'text'], ['key' => 'last_purchase', 'format' => 'date'],
            ['key' => 'days_without', 'format' => 'number'], ['key' => 'usual_gap', 'format' => 'number'],
        ];
    }

    protected function compute(Period $period): array
    {
        $names = $this->figures->names();
        $rows = [];
        foreach ($this->figures->history($period->to) as $id => $history) {
            if (! isset($names[$id]) || $history['days'] < self::MIN_PURCHASE_DAYS) {
                continue;
            }
            $gap = round($history['first']->diffInDays($history['last']) / ($history['days'] - 1), 1);
            $without = (int) $history['last']->diffInDays($period->to);
            if ($without > $gap) {
                $rows[] = [
                    'customer' => $names[$id], 'last_purchase' => $history['last']->toDateString(),
                    'days_without' => (string) $without, 'usual_gap' => number_format($gap, 1, '.', ''),
                ];
            }
        }
        // The ones furthest past their usual gap first.
        usort($rows, fn (array $a, array $b): int => ((float) $b['days_without'] / max(0.1, (float) $b['usual_gap'])) <=> ((float) $a['days_without'] / max(0.1, (float) $a['usual_gap'])));

        return ['value' => (string) count($rows), 'rows' => $rows];
    }
}
