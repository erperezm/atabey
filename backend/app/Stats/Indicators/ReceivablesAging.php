<?php

namespace App\Stats\Indicators;

use App\Stats\FinanceFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 15: receivables aging and percent overdue (ATB-14.6). At the end of the period, what
 * customers owe on credit sales grouped by how late it is, and the share of it already past its
 * due date (the value). A customer with something more than 30 days late is marked for
 * suspending credit. Decision it supports: who to cut off.
 */
final class ReceivablesAging extends RowsIndicator
{
    /** Days late after which a customer's credit should be suspended. */
    public const SUSPEND_AFTER_DAYS = 30;

    private const BUCKETS = ['current', 'd1_30', 'd31_60', 'd61_90', 'd90_plus'];

    public function __construct(private readonly FinanceFigures $figures) {}

    public function key(): string
    {
        return 'receivables_aging';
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
            ['key' => 'customer', 'format' => 'text'], ['key' => 'current', 'format' => 'money'], ['key' => 'd1_30', 'format' => 'money'],
            ['key' => 'd31_60', 'format' => 'money'], ['key' => 'd61_90', 'format' => 'money'], ['key' => 'd90_plus', 'format' => 'money'],
            ['key' => 'total', 'format' => 'money'], ['key' => 'overdue_percent', 'format' => 'percent'], ['key' => 'suspend', 'format' => 'yesno'],
        ];
    }

    protected function compute(Period $period): array
    {
        $names = $this->figures->customerNames();
        $perCustomer = [];
        $total = BigDecimal::zero();
        $overdue = BigDecimal::zero();
        foreach ($this->figures->receivables($period->to) as $row) {
            $late = (int) $row['due']->diffInDays($period->to, false);
            $bucket = match (true) {
                $late <= 0 => 'current', $late <= 30 => 'd1_30', $late <= 60 => 'd31_60', $late <= 90 => 'd61_90', default => 'd90_plus',
            };
            $perCustomer[$row['customer_id']] ??= array_fill_keys(self::BUCKETS, BigDecimal::zero()) + ['maxLate' => 0];
            $perCustomer[$row['customer_id']][$bucket] = $perCustomer[$row['customer_id']][$bucket]->plus($row['balance']);
            $perCustomer[$row['customer_id']]['maxLate'] = max($perCustomer[$row['customer_id']]['maxLate'], $late);
            $total = $total->plus($row['balance']);
            $overdue = $late > 0 ? $overdue->plus($row['balance']) : $overdue;
        }

        $rows = [];
        foreach ($perCustomer as $id => $buckets) {
            $sum = BigDecimal::zero();
            $row = ['customer' => $names[$id] ?? '#'.$id];
            foreach (self::BUCKETS as $bucket) {
                $row[$bucket] = (string) $buckets[$bucket]->toScale(2, RoundingMode::HalfUp);
                $sum = $sum->plus($buckets[$bucket]);
            }
            $late = $sum->minus($buckets['current']);
            $row['total'] = (string) $sum->toScale(2, RoundingMode::HalfUp);
            $row['overdue_percent'] = (string) $late->multipliedBy(100)->dividedBy($sum, 2, RoundingMode::HalfUp);
            $row['suspend'] = $buckets['maxLate'] > self::SUSPEND_AFTER_DAYS ? 'yes' : 'no';
            $rows[] = $row;
        }
        usort($rows, fn (array $a, array $b): int => [BigDecimal::of($b['overdue_percent'])->compareTo($a['overdue_percent']), $a['customer']] <=> [0, $b['customer']]);

        $value = $total->isPositive() ? $overdue->multipliedBy(100)->dividedBy($total, 2, RoundingMode::HalfUp) : BigDecimal::zero()->toScale(2);

        return ['value' => (string) $value, 'rows' => $rows];
    }
}
