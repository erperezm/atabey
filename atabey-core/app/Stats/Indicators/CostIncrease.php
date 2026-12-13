<?php

namespace App\Stats\Indicators;

use App\Stats\CostFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 24: purchase cost increase per product over the last 3 and 6 months (ATB-14.9). The
 * cost of a product on a day is that of the latest batch received by then; each row compares the
 * cost at the end of the period with the one 3 and 6 months before. The value is how many products
 * cost more than 3 months ago. Decision it supports: outdated sale prices.
 */
final class CostIncrease extends RowsIndicator
{
    public function __construct(private readonly CostFigures $figures) {}

    public function key(): string
    {
        return 'cost_increase';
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
            ['key' => 'product', 'format' => 'text'], ['key' => 'cost_now', 'format' => 'money'], ['key' => 'cost_3_months', 'format' => 'money'],
            ['key' => 'change_3_months', 'format' => 'percent'], ['key' => 'cost_6_months', 'format' => 'money'], ['key' => 'change_6_months', 'format' => 'percent'],
        ];
    }

    protected function compute(Period $period): array
    {
        $now = $this->figures->costsOn($period->to);
        $three = $this->figures->costsOn($period->to->copy()->subMonthsNoOverflow(3));
        $six = $this->figures->costsOn($period->to->copy()->subMonthsNoOverflow(6));

        $rows = [];
        $risen = 0;
        foreach ($now as $id => $product) {
            $change3 = isset($three[$id]) ? $this->change($product['cost'], $three[$id]['cost']) : null;
            $change6 = isset($six[$id]) ? $this->change($product['cost'], $six[$id]['cost']) : null;
            if ($change3 === null && $change6 === null) {
                continue; // No older cost to compare with.
            }
            $risen += $change3 !== null && BigDecimal::of($change3)->isPositive() ? 1 : 0;
            $rows[] = [
                'product' => $product['name'], 'cost_now' => $this->money($product['cost']),
                'cost_3_months' => isset($three[$id]) ? $this->money($three[$id]['cost']) : null, 'change_3_months' => $change3,
                'cost_6_months' => isset($six[$id]) ? $this->money($six[$id]['cost']) : null, 'change_6_months' => $change6,
            ];
        }
        usort($rows, fn (array $a, array $b): int => (float) ($b['change_3_months'] ?? -999) <=> (float) ($a['change_3_months'] ?? -999));

        return ['value' => (string) $risen, 'rows' => $rows];
    }

    private function money(string $cost): string
    {
        return (string) BigDecimal::of($cost)->toScale(2, RoundingMode::HalfUp);
    }

    /** The change in percent from an old cost to the current one; null when the old one was zero. */
    private function change(string $now, string $old): ?string
    {
        $old = BigDecimal::of($old);

        return $old->isPositive() ? (string) BigDecimal::of($now)->minus($old)->multipliedBy(100)->dividedBy($old, 2, RoundingMode::HalfUp) : null;
    }
}
