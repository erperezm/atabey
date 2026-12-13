<?php

namespace App\Stats\Indicators;

use App\Stats\FinanceFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 14: average days to collect against the credit days granted (ATB-14.6). Looks at the
 * credit sales of the period that are already paid in full: the days from the sale to the last
 * payment, and the days between the sale and its due date. The value is the average days to
 * collect; each row compares both for one customer. Decision it supports: tighten or keep credit.
 */
final class CollectionDays extends RowsIndicator
{
    public function __construct(private readonly FinanceFigures $figures) {}

    public function key(): string
    {
        return 'collection_days';
    }

    public function format(): string
    {
        return 'number';
    }

    public function higherIsBetter(): ?bool
    {
        return false;
    }

    protected function columns(): array
    {
        return [
            ['key' => 'customer', 'format' => 'text'], ['key' => 'invoices', 'format' => 'number'], ['key' => 'granted_days', 'format' => 'number'],
            ['key' => 'collect_days', 'format' => 'number'], ['key' => 'late_days', 'format' => 'number'],
        ];
    }

    protected function compute(Period $period): array
    {
        $names = $this->figures->customerNames();
        $perCustomer = [];
        $took = 0;
        $count = 0;
        foreach ($this->figures->collected($period) as $row) {
            $perCustomer[$row['customer_id']][] = $row;
            $took += $row['took'];
            $count++;
        }

        $rows = [];
        foreach ($perCustomer as $id => $sales) {
            $n = count($sales);
            $granted = BigDecimal::of(array_sum(array_column($sales, 'granted')))->dividedBy($n, 1, RoundingMode::HalfUp);
            $collect = BigDecimal::of(array_sum(array_column($sales, 'took')))->dividedBy($n, 1, RoundingMode::HalfUp);
            $rows[] = [
                'customer' => $names[$id] ?? '#'.$id, 'invoices' => (string) $n, 'granted_days' => (string) $granted,
                'collect_days' => (string) $collect, 'late_days' => (string) $collect->minus($granted),
            ];
        }
        // The ones who pay latest against what they were given first.
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($b['late_days'])->compareTo($a['late_days']));

        return ['value' => $count === 0 ? '0' : (string) BigDecimal::of($took)->dividedBy($count, 1, RoundingMode::HalfUp), 'rows' => $rows];
    }
}
