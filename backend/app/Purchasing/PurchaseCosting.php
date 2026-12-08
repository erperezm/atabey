<?php

namespace App\Purchasing;

use App\Models\Purchase;
use App\Money\Scale;
use App\Projects\ProrationMethod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What each line of a purchase really cost once the expenses are shared (ATB-5.4): its own cost,
 * its part of the expenses and the final cost of one base unit, all in pesos. The purchase must
 * have its lines (with product and packaging) and expenses loaded.
 */
final class PurchaseCosting
{
    /**
     * @return list<array{line_id: int, base_quantity: string, share: string, line_cost: string, allocated: string, original_unit_cost: string, final_unit_cost: string}>
     */
    public function for(Purchase $purchase): array
    {
        $rate = BigDecimal::of($purchase->exchange_rate);
        $rows = [];
        foreach ($purchase->lines as $line) {
            $base = BigDecimal::of($line->quantity)->multipliedBy($line->packaging->factor ?? '1');
            $rows[] = [
                'line' => $line,
                'base' => $base,
                'cost' => BigDecimal::of($line->unit_cost)->multipliedBy($line->quantity)->multipliedBy($rate)->toScale(Scale::TOTAL, RoundingMode::HalfUp),
            ];
        }

        $expenses = BigDecimal::zero();
        foreach ($purchase->expenses as $expense) {
            $expenses = $expenses->plus($expense->amount_dop);
        }

        $weights = array_map(fn (array $row): string => (string) match ($purchase->proration_method) {
            ProrationMethod::Quantity => $row['base'],
            ProrationMethod::Value => $row['cost'],
            ProrationMethod::Weight => $row['base']->multipliedBy($row['line']->product->weight_per_unit ?? '0'),
            ProrationMethod::Manual => BigDecimal::of($row['line']->proration_percent ?? '0'),
        }, $rows);
        $sum = BigDecimal::zero();
        foreach ($weights as $weight) {
            $sum = $sum->plus($weight);
        }
        // Nothing received yet (every quantity is zero): there is nothing to share the expenses by.
        $parts = $sum->isPositive()
            ? CostProrater::split((string) $expenses, $weights)
            : array_map(fn () => '0.00', $weights);

        $result = [];
        foreach ($rows as $i => $row) {
            $allocated = BigDecimal::of($parts[$i]);
            // What one base unit costs before the expenses: the cost of a package over its factor.
            $original = BigDecimal::of($row['line']->unit_cost)->multipliedBy($rate)->dividedBy($row['line']->packaging->factor ?? '1', 8, RoundingMode::HalfUp);
            $result[] = [
                'line_id' => $row['line']->id,
                'base_quantity' => (string) $row['base']->toScale(Scale::QUANTITY, RoundingMode::HalfUp),
                'share' => $sum->isPositive() ? (string) BigDecimal::of($weights[$i])->multipliedBy(100)->dividedBy($sum, 2, RoundingMode::HalfUp) : '0.00',
                'line_cost' => (string) $row['cost'],
                'allocated' => $parts[$i],
                'original_unit_cost' => (string) $original->toScale(Scale::UNIT, RoundingMode::HalfUp),
                // With nothing received yet there is nothing to share, so the unit costs what it costs.
                'final_unit_cost' => $row['base']->isPositive() ? $this->perUnit($row['cost']->plus($allocated), $row['base']) : (string) $original->toScale(Scale::UNIT, RoundingMode::HalfUp),
            ];
        }

        return $result;
    }

    private function perUnit(BigDecimal $amount, BigDecimal $units): string
    {
        return $units->isPositive() ? (string) $amount->dividedBy($units, Scale::UNIT, RoundingMode::HalfUp) : '0.0000';
    }
}
