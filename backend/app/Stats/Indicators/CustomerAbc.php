<?php

namespace App\Stats\Indicators;

use App\Stats\CustomerFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 7: ABC of customers by profit, not by sales (ATB-14.4). Same cut as the products:
 * class A makes the first 80% of the profit, B up to 95%, C the rest and those who earned nothing.
 * The value is how many customers are class A. Decision it supports: who to look after with better terms.
 */
final class CustomerAbc extends RowsIndicator
{
    public function __construct(private readonly CustomerFigures $figures) {}

    public function key(): string
    {
        return 'customer_abc';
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
            ['key' => 'customer', 'format' => 'text'], ['key' => 'total', 'format' => 'money'], ['key' => 'profit', 'format' => 'money'],
            ['key' => 'share', 'format' => 'percent'], ['key' => 'cumulative', 'format' => 'percent'], ['key' => 'class', 'format' => 'text'],
        ];
    }

    protected function compute(Period $period): array
    {
        $names = $this->figures->names();
        $bought = array_filter($this->figures->bought($period), fn (int $id): bool => isset($names[$id]), ARRAY_FILTER_USE_KEY);
        $total = BigDecimal::zero();
        foreach ($bought as $row) {
            $total = BigDecimal::of($row['profit'])->isPositive() ? $total->plus($row['profit']) : $total;
        }
        uasort($bought, fn (array $a, array $b): int => BigDecimal::of($b['profit'])->compareTo($a['profit']));

        $rows = [];
        $before = BigDecimal::zero()->toScale(2);
        $classA = 0;
        foreach ($bought as $id => $row) {
            $profit = BigDecimal::of($row['profit']);
            $share = $total->isPositive() && $profit->isPositive()
                ? $profit->multipliedBy(100)->dividedBy($total, 2, RoundingMode::HalfUp) : BigDecimal::zero()->toScale(2);
            $class = match (true) {
                ! $profit->isPositive() => 'C',
                $before->isLessThan(80) => 'A',
                $before->isLessThan(95) => 'B',
                default => 'C',
            };
            $before = $before->plus($share);
            $classA += $class === 'A' ? 1 : 0;
            $rows[] = [
                'customer' => $names[$id], 'total' => (string) BigDecimal::of($row['total'])->toScale(2, RoundingMode::HalfUp),
                'profit' => (string) $profit->toScale(2, RoundingMode::HalfUp), 'share' => (string) $share, 'cumulative' => (string) $before, 'class' => $class,
            ];
        }

        return ['value' => (string) $classA, 'rows' => $rows];
    }
}
