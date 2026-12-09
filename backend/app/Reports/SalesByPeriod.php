<?php

namespace App\Reports;

use App\Projects\CurrentProject;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sales, cost and profit by day, week, month or year (ATB-12.5), compared with the period of the
 * same length just before. Amounts are pesos without ITBIS and after discounts; voided sales count
 * for nothing. Days are summed in the database and folded into buckets here, so the grouping does
 * not depend on the SQL dialect. A week starts on Monday.
 */
final class SalesByPeriod
{
    public const GRANULARITIES = ['day', 'week', 'month', 'year'];

    public function __construct(private readonly CurrentProject $current) {}

    /**
     * @return array{period: array{from: string, to: string, days: int}, granularity: string, rows: list<array<string, string|null>>, total: array<string, string|null>, previous: array<string, string|null>}
     */
    public function for(Period $period, string $granularity): array
    {
        $buckets = [];
        foreach ($this->perDay($period) as $day => $figures) {
            $key = $this->bucketStart(Carbon::parse($day), $granularity)->toDateString();
            $buckets[$key] ??= ['sales' => BigDecimal::zero(), 'cost' => BigDecimal::zero()];
            $buckets[$key]['sales'] = $buckets[$key]['sales']->plus($figures['sales']);
            $buckets[$key]['cost'] = $buckets[$key]['cost']->plus($figures['cost']);
        }
        ksort($buckets);

        $rows = [];
        foreach ($buckets as $start => $figures) {
            $rows[] = ['period' => $start] + $this->format($figures['sales'], $figures['cost']);
        }

        return [
            'period' => $period->toArray(),
            'granularity' => $granularity,
            'rows' => $rows,
            'total' => $this->total($period),
            'previous' => $this->total($period->previous()),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function total(Period $period): array
    {
        $sales = BigDecimal::zero();
        $cost = BigDecimal::zero();
        foreach ($this->perDay($period) as $figures) {
            $sales = $sales->plus($figures['sales']);
            $cost = $cost->plus($figures['cost']);
        }

        return $this->format($sales, $cost);
    }

    /**
     * Sales and cost of each day that had sales.
     *
     * @return array<string, array{sales: BigDecimal, cost: BigDecimal}>
     */
    private function perDay(Period $period): array
    {
        $rows = DB::table('sale_lines as l')->join('sales as s', 's.id', '=', 'l.sale_id')
            ->where('s.project_id', $this->current->id())->whereNull('s.voided_at')
            ->whereBetween('s.sold_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->groupBy('s.sold_on')->selectRaw('s.sold_on, SUM(l.net_amount) as sales, SUM(l.cost) as cost')->get();

        $days = [];
        foreach ($rows as $row) {
            $days[Carbon::parse((string) $row->sold_on)->toDateString()] = ['sales' => BigDecimal::of((string) $row->sales), 'cost' => BigDecimal::of((string) $row->cost)];
        }

        return $days;
    }

    private function bucketStart(Carbon $day, string $granularity): Carbon
    {
        return match ($granularity) {
            'week' => $day->copy()->startOfWeek(Carbon::MONDAY),
            'month' => $day->copy()->startOfMonth(),
            'year' => $day->copy()->startOfYear(),
            default => $day->copy()->startOfDay(),
        };
    }

    /**
     * @return array<string, string|null>
     */
    private function format(BigDecimal $sales, BigDecimal $cost): array
    {
        $sales = $sales->toScale(2, RoundingMode::HalfUp);
        $cost = $cost->toScale(2, RoundingMode::HalfUp);
        $profit = $sales->minus($cost);

        return [
            'sales' => (string) $sales,
            'cost' => (string) $cost,
            'profit' => (string) $profit,
            // Percent of the sales; empty when nothing was sold.
            'margin' => $sales->isZero() ? null : (string) $profit->multipliedBy(100)->dividedBy($sales, 2, RoundingMode::HalfUp),
        ];
    }
}
