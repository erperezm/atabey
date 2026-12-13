<?php

namespace App\Stats\Indicators;

use App\Stats\CostFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 23: shrinkage as a percent of sales, by reason, warehouse and location (ATB-14.9). The
 * cost of what was lost over the sales of the period (without ITBIS); the value is the percent for
 * all of it. Decision it supports: where to improve storage and handling.
 */
final class ShrinkageShare extends RowsIndicator
{
    public function __construct(private readonly CostFigures $figures) {}

    public function key(): string
    {
        return 'shrinkage_share';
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
        return [
            ['key' => 'reason', 'format' => 'text'], ['key' => 'warehouse', 'format' => 'text'], ['key' => 'location', 'format' => 'text'],
            ['key' => 'cost', 'format' => 'money'], ['key' => 'share', 'format' => 'percent'],
        ];
    }

    protected function compute(Period $period): array
    {
        $sales = BigDecimal::of($this->figures->sales($period));
        $rows = [];
        $total = BigDecimal::zero();
        foreach ($this->figures->shrinkage($period) as $row) {
            $cost = BigDecimal::of($row->cost);
            $total = $total->plus($cost);
            $rows[] = [
                'reason' => $row->reason, 'warehouse' => $row->warehouse, 'location' => $row->location,
                'cost' => (string) $cost->toScale(2, RoundingMode::HalfUp), 'share' => $this->share($cost, $sales),
            ];
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($b['cost'])->compareTo($a['cost']));

        return ['value' => $this->share($total, $sales) ?? '0.00', 'rows' => $rows];
    }

    /** A cost as a percent of sales; null when nothing was sold. */
    private function share(BigDecimal $cost, BigDecimal $sales): ?string
    {
        return $sales->isPositive() ? (string) $cost->multipliedBy(100)->dividedBy($sales, 2, RoundingMode::HalfUp) : null;
    }
}
