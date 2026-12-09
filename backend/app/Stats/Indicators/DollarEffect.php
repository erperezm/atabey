<?php

namespace App\Stats\Indicators;

use App\Stats\CostFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 25: exchange rate effect on the cost of USD purchases (ATB-14.9). For the debts paid in
 * dollars during the period, what the dollars cost when paid against what they cost when invoiced,
 * in pesos, per supplier: positive is a loss, negative a gain. The value is the total. Decision it
 * supports: when to buy dollars or adjust prices.
 */
final class DollarEffect extends RowsIndicator
{
    public function __construct(private readonly CostFigures $figures) {}

    public function key(): string
    {
        return 'dollar_effect';
    }

    public function format(): string
    {
        return 'money';
    }

    public function higherIsBetter(): ?bool
    {
        return false;
    }

    protected function columns(): array
    {
        return [['key' => 'supplier', 'format' => 'text'], ['key' => 'paid_usd', 'format' => 'money'], ['key' => 'difference', 'format' => 'money']];
    }

    protected function compute(Period $period): array
    {
        $rows = [];
        $total = BigDecimal::zero();
        foreach ($this->figures->dollarEffect($period) as $row) {
            $difference = BigDecimal::of($row->difference);
            $total = $total->plus($difference);
            $rows[] = [
                'supplier' => $row->supplier, 'paid_usd' => (string) BigDecimal::of($row->paid)->toScale(2, RoundingMode::HalfUp),
                'difference' => (string) $difference->toScale(2, RoundingMode::HalfUp),
            ];
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($b['difference'])->abs()->compareTo(BigDecimal::of($a['difference'])->abs()));

        return ['value' => (string) $total->toScale(2, RoundingMode::HalfUp), 'rows' => $rows];
    }
}
