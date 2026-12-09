<?php

namespace App\Stats\Indicators;

use App\Stats\Period;
use App\Stats\ProfitFigures;
use Brick\Math\RoundingMode;

/**
 * Indicator 18: net profit of the project and its monthly trend (ATB-14.7). Net profit is the
 * profit of the sales (without ITBIS, after discounts, minus their cost) minus the general expenses
 * and the cost of what was lost to shrinkage. The value is the net profit of the period; the rows
 * are the last six months up to the end of the period, the current one only up to its end date.
 * Decision it supports: which project grows and which to review.
 */
final class NetProfit extends RowsIndicator
{
    private const MONTHS = 6;

    public function __construct(private readonly ProfitFigures $figures) {}

    public function key(): string
    {
        return 'net_profit';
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
            ['key' => 'month', 'format' => 'text'], ['key' => 'sales_profit', 'format' => 'money'], ['key' => 'expenses', 'format' => 'money'],
            ['key' => 'shrinkage', 'format' => 'money'], ['key' => 'net', 'format' => 'money'],
        ];
    }

    protected function compute(Period $period): array
    {
        $rows = [];
        for ($back = self::MONTHS - 1; $back >= 0; $back--) {
            $start = $period->to->copy()->startOfMonth()->subMonthsNoOverflow($back);
            $end = $back === 0 ? $period->to->copy() : $start->copy()->endOfMonth()->startOfDay();
            $rows[] = ['month' => $start->format('Y-m')] + $this->figuresFor(new Period($start, $end));
        }

        return ['value' => $this->figuresFor($period)['net'], 'rows' => $rows];
    }

    /**
     * @return array{sales_profit: string, expenses: string, shrinkage: string, net: string}
     */
    private function figuresFor(Period $period): array
    {
        $profit = $this->figures->salesProfit($period);
        $expenses = $this->figures->expenses($period);
        $shrinkage = $this->figures->shrinkage($period);

        return [
            'sales_profit' => (string) $profit->toScale(2, RoundingMode::HalfUp), 'expenses' => (string) $expenses->toScale(2, RoundingMode::HalfUp),
            'shrinkage' => (string) $shrinkage->toScale(2, RoundingMode::HalfUp),
            'net' => (string) $profit->minus($expenses)->minus($shrinkage)->toScale(2, RoundingMode::HalfUp),
        ];
    }
}
