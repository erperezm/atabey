<?php

namespace App\Stats\Indicators;

use App\Stats\Period;
use App\Stats\ProductFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 2: days of inventory and turnover (ATB-14.3). The value is how many days the stock
 * of the end of the period would last at the cost of goods sold per day in it; each row gives it
 * for one product, with the turnover (times the stock was sold in the period). Decision it
 * supports: buy less, or more often.
 */
final class InventoryDays extends RowsIndicator
{
    public function __construct(private readonly ProductFigures $figures) {}

    public function key(): string
    {
        return 'inventory_days';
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
            ['key' => 'product', 'format' => 'text'], ['key' => 'stock_value', 'format' => 'money'],
            ['key' => 'cost_sold', 'format' => 'money'], ['key' => 'days', 'format' => 'number'], ['key' => 'turnover', 'format' => 'number'],
        ];
    }

    protected function compute(Period $period): array
    {
        $products = $this->figures->products();
        $stock = [];
        foreach ($this->figures->stockAt($period->to) as $batch) {
            $stock[$batch->product_id] = ($stock[$batch->product_id] ?? BigDecimal::zero())
                ->plus(BigDecimal::of($batch->quantity)->multipliedBy($batch->unit_cost));
        }
        $sold = $this->figures->sold($period);

        $rows = [];
        $totalStock = BigDecimal::zero();
        $totalCost = BigDecimal::zero();
        foreach ($products as $id => $product) {
            $value = $stock[$id] ?? BigDecimal::zero();
            $cost = BigDecimal::of($sold[$id]['cost'] ?? '0');
            if ($value->isZero() && $cost->isZero()) {
                continue;
            }
            $totalStock = $totalStock->plus($value);
            $totalCost = $totalCost->plus($cost);
            $rows[] = [
                'product' => $product->name, 'stock_value' => (string) $value->toScale(2, RoundingMode::HalfUp),
                'cost_sold' => (string) $cost->toScale(2, RoundingMode::HalfUp),
                'days' => $this->days($value, $cost, $period->days()),
                'turnover' => $value->isPositive() ? (string) $cost->dividedBy($value, 2, RoundingMode::HalfUp) : null,
            ];
        }
        // The slowest-moving first; products that sold nothing (no days) go last.
        usort($rows, fn (array $a, array $b): int => $a['days'] === null || $b['days'] === null
            ? ($a['days'] === null) <=> ($b['days'] === null)
            : BigDecimal::of($b['days'])->compareTo($a['days']));

        return ['value' => $this->days($totalStock, $totalCost, $period->days()) ?? '0', 'rows' => $rows];
    }

    /** Days the stock lasts at the pace of the period; null when nothing was sold. */
    private function days(BigDecimal $stockValue, BigDecimal $costSold, int $periodDays): ?string
    {
        if (! $costSold->isPositive()) {
            return null;
        }

        return (string) $stockValue->multipliedBy($periodDays)->dividedBy($costSold, 1, RoundingMode::HalfUp);
    }
}
