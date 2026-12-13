<?php

namespace App\Stats\Indicators;

use App\Stats\CostFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 22: freight per unit and per kilo, by supplier and origin (ATB-14.9). The freight is
 * every expense added to a purchase of the period (they are the cost of bringing the goods in), in
 * pesos, over the units received and over their weight; the kilos count only when every product of
 * the purchase has a weight. The value is the freight per unit of all the purchases. Decision it
 * supports: who to negotiate freight with.
 */
final class FreightPerUnit extends RowsIndicator
{
    public function __construct(private readonly CostFigures $figures) {}

    public function key(): string
    {
        return 'freight_per_unit';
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
            ['key' => 'supplier', 'format' => 'text'], ['key' => 'origin', 'format' => 'text'], ['key' => 'freight', 'format' => 'money'],
            ['key' => 'units', 'format' => 'number'], ['key' => 'per_unit', 'format' => 'money'], ['key' => 'kilos', 'format' => 'number'], ['key' => 'per_kilo', 'format' => 'money'],
        ];
    }

    protected function compute(Period $period): array
    {
        $groups = [];
        $freight = BigDecimal::zero();
        $units = BigDecimal::zero();
        foreach ($this->figures->purchases($period) as $purchase) {
            if (! BigDecimal::of($purchase->expenses)->isPositive()) {
                continue; // Bought without anything added: no freight to compare.
            }
            $key = $purchase->supplier_id.'|'.($purchase->origin ?? '');
            $group = $groups[$key] ?? ['supplier' => $purchase->supplier, 'origin' => $purchase->origin, 'freight' => BigDecimal::zero(), 'units' => BigDecimal::zero(), 'kilos' => BigDecimal::zero(), 'weighed' => BigDecimal::zero()];
            $group['freight'] = $group['freight']->plus($purchase->expenses);
            $group['units'] = $group['units']->plus($purchase->units);
            if ($purchase->unweighed === 0) {
                $group['kilos'] = $group['kilos']->plus($purchase->kilos);
                $group['weighed'] = $group['weighed']->plus($purchase->expenses);
            }
            $groups[$key] = $group;
            $freight = $freight->plus($purchase->expenses);
            $units = $units->plus($purchase->units);
        }

        $rows = [];
        foreach ($groups as $group) {
            $rows[] = [
                'supplier' => $group['supplier'], 'origin' => $group['origin'], 'freight' => (string) $group['freight']->toScale(2, RoundingMode::HalfUp),
                'units' => (string) $group['units']->toScale(3, RoundingMode::HalfUp),
                'per_unit' => $group['units']->isPositive() ? (string) $group['freight']->dividedBy($group['units'], 2, RoundingMode::HalfUp) : null,
                'kilos' => (string) $group['kilos']->toScale(3, RoundingMode::HalfUp),
                // Per kilo only over the purchases whose weight is known.
                'per_kilo' => $group['kilos']->isPositive() ? (string) $group['weighed']->dividedBy($group['kilos'], 2, RoundingMode::HalfUp) : null,
            ];
        }
        usort($rows, fn (array $a, array $b): int => (float) ($b['per_unit'] ?? 0) <=> (float) ($a['per_unit'] ?? 0));

        return ['value' => $units->isPositive() ? (string) $freight->dividedBy($units, 2, RoundingMode::HalfUp) : '0.00', 'rows' => $rows];
    }
}
