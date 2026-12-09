<?php

namespace App\Stats\Indicators;

use App\Stats\Period;
use App\Stats\ProductFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 6: ABC analysis of products by profit (ATB-14.3). Class A is the products that make
 * the first 80% of the profit (the product that crosses the line is in), B up to 95%, C the rest;
 * products that earned nothing are C. The value is how many products are class A. Decision it
 * supports: where to focus stock and sales effort.
 */
final class ProductAbc extends RowsIndicator
{
    /** Cumulative share of the profit where classes A and B end, in percent. */
    private const A_UP_TO = 80;

    private const B_UP_TO = 95;

    public function __construct(private readonly ProductFigures $figures) {}

    public function key(): string
    {
        return 'product_abc';
    }

    public function format(): string
    {
        return 'number';
    }

    public function higherIsBetter(): ?bool
    {
        return null;
    }

    protected function columns(): array
    {
        return [
            ['key' => 'product', 'format' => 'text'], ['key' => 'profit', 'format' => 'money'], ['key' => 'share', 'format' => 'percent'],
            ['key' => 'cumulative', 'format' => 'percent'], ['key' => 'class', 'format' => 'text'],
        ];
    }

    protected function compute(Period $period): array
    {
        $products = $this->figures->products();
        $profits = [];
        $total = BigDecimal::zero();
        foreach ($this->figures->sold($period) as $productId => $sold) {
            if (! isset($products[$productId])) {
                continue;
            }
            $profit = BigDecimal::of($sold['net'])->minus($sold['cost']);
            $profits[$productId] = $profit;
            if ($profit->isPositive()) {
                $total = $total->plus($profit);
            }
        }
        uasort($profits, fn (BigDecimal $a, BigDecimal $b): int => $b->compareTo($a));

        $rows = [];
        $before = BigDecimal::zero()->toScale(2); // Share of the profit made by the products above this one.
        $classA = 0;
        foreach ($profits as $productId => $profit) {
            $share = $total->isPositive() && $profit->isPositive()
                ? $profit->multipliedBy(100)->dividedBy($total, 2, RoundingMode::HalfUp) : BigDecimal::zero()->toScale(2);
            $class = match (true) {
                ! $profit->isPositive() => 'C',
                $before->isLessThan(self::A_UP_TO) => 'A',
                $before->isLessThan(self::B_UP_TO) => 'B',
                default => 'C',
            };
            $before = $before->plus($share);
            $classA += $class === 'A' ? 1 : 0;
            $rows[] = [
                'product' => $products[$productId]->name, 'profit' => (string) $profit->toScale(2, RoundingMode::HalfUp),
                'share' => (string) $share, 'cumulative' => (string) $before, 'class' => $class,
            ];
        }

        return ['value' => (string) $classA, 'rows' => $rows];
    }
}
