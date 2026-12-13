<?php

namespace App\Stats\Indicators;

use App\Stats\Period;
use App\Stats\SellerFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 13: overdue receivables from each seller's sales (ATB-14.5). The value is what is
 * owed on credit sales that were due before the end of the period; each row is one seller. It
 * uses what has been paid up to today. Decision it supports: who sells on credit without collecting.
 */
final class SellerOverdue extends RowsIndicator
{
    public function __construct(private readonly SellerFigures $figures) {}

    public function key(): string
    {
        return 'seller_overdue';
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
            ['key' => 'seller', 'format' => 'text'], ['key' => 'invoices', 'format' => 'number'],
            ['key' => 'amount', 'format' => 'money'], ['key' => 'oldest_due', 'format' => 'date'],
        ];
    }

    protected function compute(Period $period): array
    {
        $names = $this->figures->names();
        $rows = [];
        $total = BigDecimal::zero();
        foreach ($this->figures->overdue($period) as $id => $row) {
            $total = $total->plus($row['amount']);
            $rows[] = [
                'seller' => $names[$id] ?? '#'.$id, 'invoices' => (string) $row['invoices'],
                'amount' => (string) BigDecimal::of($row['amount'])->toScale(2, RoundingMode::HalfUp), 'oldest_due' => $row['oldest_due'],
            ];
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($b['amount'])->compareTo($a['amount']));

        return ['value' => (string) $total->toScale(2, RoundingMode::HalfUp), 'rows' => $rows];
    }
}
