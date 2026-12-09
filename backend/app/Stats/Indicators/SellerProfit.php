<?php

namespace App\Stats\Indicators;

use App\Stats\Period;
use App\Stats\SellerFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 11: profit per seller and its trend (ATB-14.5). The value is the profit of all the
 * sellers in the period; each row gives a seller's profit, their sales and the profit of the
 * period before with the change. Decision it supports: fair commissions and targets.
 */
final class SellerProfit extends RowsIndicator
{
    public function __construct(private readonly SellerFigures $figures) {}

    public function key(): string
    {
        return 'seller_profit';
    }

    public function format(): string
    {
        return 'money';
    }

    public function higherIsBetter(): ?bool
    {
        return true;
    }

    protected function columns(): array
    {
        return [
            ['key' => 'seller', 'format' => 'text'], ['key' => 'sales', 'format' => 'number'], ['key' => 'profit', 'format' => 'money'],
            ['key' => 'previous_profit', 'format' => 'money'], ['key' => 'change', 'format' => 'percent'],
        ];
    }

    protected function compute(Period $period): array
    {
        $names = $this->figures->names();
        $now = $this->figures->sold($period);
        $before = $this->figures->sold($period->previous());

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($now as $id => $row) {
            $profit = BigDecimal::of($row['profit']);
            $total = $total->plus($profit);
            $previous = BigDecimal::of($before[$id]['profit'] ?? '0');
            $rows[] = [
                'seller' => $names[$id] ?? '#'.$id, 'sales' => (string) $row['sales'], 'profit' => (string) $profit->toScale(2, RoundingMode::HalfUp),
                'previous_profit' => (string) $previous->toScale(2, RoundingMode::HalfUp),
                'change' => $previous->isZero() ? null : (string) $profit->minus($previous)->multipliedBy(100)->dividedBy($previous->abs(), 1, RoundingMode::HalfUp),
            ];
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($b['profit'])->compareTo($a['profit']));

        return ['value' => (string) $total->toScale(2, RoundingMode::HalfUp), 'rows' => $rows];
    }
}
