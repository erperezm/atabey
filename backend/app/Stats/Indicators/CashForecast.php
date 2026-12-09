<?php

namespace App\Stats\Indicators;

use App\Stats\FinanceFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 17: 4-week cash flow forecast (ATB-14.6). For each of the four weeks after the period,
 * the collections expected (receivables falling due) minus the payments committed (payables falling
 * due); what is already overdue is expected in the first week. The value is the net of the four
 * weeks. Decision it supports: whether there is cash for the next purchase.
 */
final class CashForecast extends RowsIndicator
{
    private const WEEKS = 4;

    public function __construct(private readonly FinanceFigures $figures) {}

    public function key(): string
    {
        return 'cash_forecast';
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
            ['key' => 'week_from', 'format' => 'date'], ['key' => 'week_to', 'format' => 'date'], ['key' => 'collections', 'format' => 'money'],
            ['key' => 'payments', 'format' => 'money'], ['key' => 'net', 'format' => 'money'], ['key' => 'cumulative', 'format' => 'money'],
        ];
    }

    protected function compute(Period $period): array
    {
        $in = array_fill(0, self::WEEKS, BigDecimal::zero());
        $out = array_fill(0, self::WEEKS, BigDecimal::zero());
        $place = function (array &$weeks, $due, BigDecimal $amount) use ($period): void {
            $days = (int) $period->to->diffInDays($due, false); // Days after the period; zero or less is already due.
            if ($days > self::WEEKS * 7) {
                return;
            }
            $week = max(0, intdiv(max(1, $days) - 1, 7));
            $weeks[$week] = $weeks[$week]->plus($amount);
        };
        foreach ($this->figures->receivables($period->to) as $row) {
            $place($in, $row['due'], $row['balance']);
        }
        foreach ($this->figures->payables($period->to) as $row) {
            $place($out, $row['due'], $row['balance']);
        }

        $rows = [];
        $running = BigDecimal::zero();
        for ($week = 0; $week < self::WEEKS; $week++) {
            $net = $in[$week]->minus($out[$week]);
            $running = $running->plus($net);
            $rows[] = [
                'week_from' => $period->to->copy()->addDays($week * 7 + 1)->toDateString(), 'week_to' => $period->to->copy()->addDays($week * 7 + 7)->toDateString(),
                'collections' => (string) $in[$week]->toScale(2, RoundingMode::HalfUp), 'payments' => (string) $out[$week]->toScale(2, RoundingMode::HalfUp),
                'net' => (string) $net->toScale(2, RoundingMode::HalfUp), 'cumulative' => (string) $running->toScale(2, RoundingMode::HalfUp),
            ];
        }

        return ['value' => (string) $running->toScale(2, RoundingMode::HalfUp), 'rows' => $rows];
    }
}
