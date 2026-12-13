<?php

namespace App\Stats\Indicators;

use App\Stats\CustomerFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 9: average ticket and purchase frequency (ATB-14.4). The value is the average ticket
 * (total of the sales over their number) of the customers of the period; each row gives the
 * ticket, the purchases and the average days between them. Decision it supports: volume offers or bundles.
 */
final class CustomerTicket extends RowsIndicator
{
    public function __construct(private readonly CustomerFigures $figures) {}

    public function key(): string
    {
        return 'customer_ticket';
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
            ['key' => 'customer', 'format' => 'text'], ['key' => 'purchases', 'format' => 'number'],
            ['key' => 'total', 'format' => 'money'], ['key' => 'ticket', 'format' => 'money'], ['key' => 'every_days', 'format' => 'number'],
        ];
    }

    protected function compute(Period $period): array
    {
        $names = $this->figures->names();
        $rows = [];
        $sales = 0;
        $total = BigDecimal::zero();
        foreach ($this->figures->bought($period) as $id => $row) {
            if (! isset($names[$id])) {
                continue;
            }
            $sales += $row['purchases'];
            $total = $total->plus($row['total']);
            $rows[] = [
                'customer' => $names[$id], 'purchases' => (string) $row['purchases'],
                'total' => (string) BigDecimal::of($row['total'])->toScale(2, RoundingMode::HalfUp),
                'ticket' => (string) BigDecimal::of($row['total'])->dividedBy($row['purchases'], 2, RoundingMode::HalfUp),
                'every_days' => (string) BigDecimal::of($period->days())->dividedBy($row['purchases'], 1, RoundingMode::HalfUp),
            ];
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($b['total'])->compareTo($a['total']));

        return ['value' => $sales === 0 ? '0.00' : (string) $total->dividedBy($sales, 2, RoundingMode::HalfUp), 'rows' => $rows];
    }
}
