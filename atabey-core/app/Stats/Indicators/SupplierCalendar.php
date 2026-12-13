<?php

namespace App\Stats\Indicators;

use App\Stats\FinanceFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * Indicator 16: supplier payment calendar for the 30 days after the period (ATB-14.6). What is
 * owed that is already past due plus what falls due in the next 30 days, in pesos; each row is a
 * supplier, so the ones we owe most come first. The value is the total. Decision it supports:
 * when and whom to pay first.
 */
final class SupplierCalendar extends RowsIndicator
{
    private const DAYS = 30;

    public function __construct(private readonly FinanceFigures $figures) {}

    public function key(): string
    {
        return 'supplier_calendar';
    }

    public function format(): string
    {
        return 'money';
    }

    public function higherIsBetter(): ?bool
    {
        return false;
    }

    protected function columns(): array
    {
        return [
            ['key' => 'supplier', 'format' => 'text'], ['key' => 'overdue', 'format' => 'money'], ['key' => 'next_30', 'format' => 'money'],
            ['key' => 'total', 'format' => 'money'], ['key' => 'first_due', 'format' => 'date'],
        ];
    }

    protected function compute(Period $period): array
    {
        $names = $this->figures->supplierNames();
        $limit = $period->to->copy()->addDays(self::DAYS);
        /** @var array<int, array{overdue: BigDecimal, next: BigDecimal, first: Carbon}> $perSupplier */
        $perSupplier = [];
        $total = BigDecimal::zero();
        foreach ($this->figures->payables($period->to) as $row) {
            if ($row['due']->gt($limit)) {
                continue; // Falls due after the calendar.
            }
            $late = $row['due']->lt($period->to);
            $entry = $perSupplier[$row['supplier_id']] ?? ['overdue' => BigDecimal::zero(), 'next' => BigDecimal::zero(), 'first' => $row['due']];
            $kind = $late ? 'overdue' : 'next';
            $entry[$kind] = $entry[$kind]->plus($row['balance']);
            $entry['first'] = $entry['first']->lt($row['due']) ? $entry['first'] : $row['due'];
            $perSupplier[$row['supplier_id']] = $entry;
            $total = $total->plus($row['balance']);
        }

        $rows = [];
        foreach ($perSupplier as $id => $entry) {
            $rows[] = [
                'supplier' => $names[$id] ?? '#'.$id, 'overdue' => (string) $entry['overdue']->toScale(2, RoundingMode::HalfUp),
                'next_30' => (string) $entry['next']->toScale(2, RoundingMode::HalfUp),
                'total' => (string) $entry['overdue']->plus($entry['next'])->toScale(2, RoundingMode::HalfUp), 'first_due' => $entry['first']->toDateString(),
            ];
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($b['total'])->compareTo($a['total']));

        return ['value' => (string) $total->toScale(2, RoundingMode::HalfUp), 'rows' => $rows];
    }
}
