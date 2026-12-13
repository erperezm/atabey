<?php

namespace App\Stats\Indicators;

use App\Numbering\DocumentType;
use App\Stats\CostFigures;
use App\Stats\Period;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 21: import cost as a percent of the value of the goods, per container (ATB-14.9). Every
 * expense added to a container purchase counts (freight, customs, transport…), in pesos, over the
 * value of its goods. The value is the percent for all the containers of the period. Decision it
 * supports: import or buy locally.
 */
final class ImportCostShare extends RowsIndicator
{
    public function __construct(private readonly CostFigures $figures) {}

    public function key(): string
    {
        return 'import_cost_share';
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
            ['key' => 'purchase', 'format' => 'text'], ['key' => 'supplier', 'format' => 'text'], ['key' => 'goods', 'format' => 'money'],
            ['key' => 'import_cost', 'format' => 'money'], ['key' => 'share', 'format' => 'percent'],
        ];
    }

    protected function compute(Period $period): array
    {
        $rows = [];
        $goods = BigDecimal::zero();
        $cost = BigDecimal::zero();
        foreach ($this->figures->purchases($period) as $purchase) {
            if ($purchase->kind !== 'container') {
                continue;
            }
            $value = BigDecimal::of($purchase->goods);
            $expenses = BigDecimal::of($purchase->expenses);
            $goods = $goods->plus($value);
            $cost = $cost->plus($expenses);
            $rows[] = [
                'purchase' => $purchase->number === null ? '#'.$purchase->id : DocumentType::Purchase->reference($purchase->number), 'supplier' => $purchase->supplier,
                'goods' => (string) $value->toScale(2, RoundingMode::HalfUp), 'import_cost' => (string) $expenses->toScale(2, RoundingMode::HalfUp),
                'share' => $value->isPositive() ? (string) $expenses->multipliedBy(100)->dividedBy($value, 2, RoundingMode::HalfUp) : null,
            ];
        }
        usort($rows, fn (array $a, array $b): int => (float) ($b['share'] ?? 0) <=> (float) ($a['share'] ?? 0));

        $value = $goods->isPositive() ? $cost->multipliedBy(100)->dividedBy($goods, 2, RoundingMode::HalfUp) : BigDecimal::zero()->toScale(2);

        return ['value' => (string) $value, 'rows' => $rows];
    }
}
