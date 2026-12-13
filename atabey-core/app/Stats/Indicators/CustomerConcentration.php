<?php

namespace App\Stats\Indicators;

use App\Stats\CustomerFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 10: concentration (ATB-14.4). The value is the percent of the profit of the period
 * that comes from the five customers who earned the most; the rows are those five. The higher it
 * is, the more the business depends on few customers.
 */
final class CustomerConcentration extends RowsIndicator
{
    private const TOP = 5;

    public function __construct(private readonly CustomerFigures $figures) {}

    public function key(): string
    {
        return 'customer_concentration';
    }

    public function format(): string
    {
        return 'percent';
    }

    public function higherIsBetter(): ?bool
    {
        return false;
    }

    protected function columns(): array
    {
        return [['key' => 'customer', 'format' => 'text'], ['key' => 'profit', 'format' => 'money'], ['key' => 'share', 'format' => 'percent']];
    }

    protected function compute(Period $period): array
    {
        $names = $this->figures->names();
        $profits = [];
        $total = BigDecimal::zero();
        foreach ($this->figures->bought($period) as $id => $row) {
            if (isset($names[$id])) {
                $profits[$id] = BigDecimal::of($row['profit']);
                $total = $total->plus($row['profit']);
            }
        }
        uasort($profits, fn (BigDecimal $a, BigDecimal $b): int => $b->compareTo($a));

        $rows = [];
        $top = BigDecimal::zero();
        foreach (array_slice($profits, 0, self::TOP, true) as $id => $profit) {
            $top = $top->plus($profit);
            $rows[] = [
                'customer' => $names[$id], 'profit' => (string) $profit->toScale(2, RoundingMode::HalfUp),
                'share' => $total->isPositive() ? (string) $profit->multipliedBy(100)->dividedBy($total, 2, RoundingMode::HalfUp) : '0.00',
            ];
        }
        $value = $total->isPositive() ? $top->multipliedBy(100)->dividedBy($total, 2, RoundingMode::HalfUp) : BigDecimal::zero()->toScale(2);

        return ['value' => (string) $value, 'rows' => $rows];
    }
}
