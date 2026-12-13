<?php

namespace App\Stats\Indicators;

use App\Models\PurchaseLine;
use App\Reports\PurchaseProfitability;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 19: the real profit of each batch or container against what was expected when it
 * was bought (ATB-14.7). Of the purchases made in the period that have sold something, the real
 * margin (profit over sales so far) is set against the expected one: what the suggested prices
 * would earn over the final cost. The value is the average gap in margin points, real minus
 * expected. Decision it supports: whether to repeat that purchase with that supplier.
 */
final class PurchaseVsExpected extends RowsIndicator
{
    public function __construct(private readonly PurchaseProfitability $profitability) {}

    public function key(): string
    {
        return 'purchase_vs_expected';
    }

    public function format(): string
    {
        return 'percent';
    }

    public function higherIsBetter(): ?bool
    {
        return true;
    }

    protected function columns(): array
    {
        return [
            ['key' => 'purchase', 'format' => 'text'], ['key' => 'supplier', 'format' => 'text'], ['key' => 'invested', 'format' => 'money'],
            ['key' => 'sales', 'format' => 'money'], ['key' => 'profit', 'format' => 'money'], ['key' => 'margin', 'format' => 'percent'],
            ['key' => 'expected_margin', 'format' => 'percent'], ['key' => 'gap_points', 'format' => 'percent'],
        ];
    }

    protected function compute(Period $period): array
    {
        $rows = [];
        $gaps = [];
        foreach ($this->profitability->between($period->from->toDateString(), $period->to->toDateString()) as $purchase) {
            $expected = $this->expectedMargin((int) $purchase['purchase']['id']);
            if ($purchase['margin'] === null || $expected === null) {
                continue; // Nothing sold yet, or nothing to compare with.
            }
            $gap = BigDecimal::of($purchase['margin'])->minus($expected);
            $gaps[] = $gap;
            $rows[] = [
                'purchase' => $purchase['purchase']['reference'], 'supplier' => $purchase['purchase']['supplier'], 'invested' => $purchase['invested'],
                'sales' => $purchase['sales'], 'profit' => $purchase['profit'], 'margin' => $purchase['margin'],
                'expected_margin' => (string) $expected, 'gap_points' => (string) $gap,
            ];
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($a['gap_points'])->compareTo($b['gap_points']));

        $value = $gaps === [] ? BigDecimal::zero()->toScale(2)
            : BigDecimal::sum(...$gaps)->dividedBy(count($gaps), 2, RoundingMode::HalfUp);

        return ['value' => (string) $value, 'rows' => $rows];
    }

    /** The margin the suggested prices of a purchase would give over its final cost; null without any. */
    private function expectedMargin(int $purchaseId): ?BigDecimal
    {
        $sales = BigDecimal::zero();
        $profit = BigDecimal::zero();
        foreach (PurchaseLine::query()->where('purchase_id', $purchaseId)->whereNotNull('suggested_price')->whereNotNull('final_unit_cost')->with('packaging')->get() as $line) {
            $units = BigDecimal::of($line->quantity)->multipliedBy($line->packaging->factor ?? '1');
            $sales = $sales->plus($units->multipliedBy($line->suggested_price));
            $profit = $profit->plus($units->multipliedBy(BigDecimal::of($line->suggested_price)->minus($line->final_unit_cost)));
        }

        return $sales->isPositive() ? $profit->multipliedBy(100)->dividedBy($sales, 2, RoundingMode::HalfUp) : null;
    }
}
