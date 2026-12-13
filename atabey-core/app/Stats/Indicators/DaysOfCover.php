<?php

namespace App\Stats\Indicators;

use App\Stats\Period;
use App\Stats\ProductFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 5: days of cover and suggested reorder (ATB-14.3). A projection: how many days the
 * stock lasts at the pace of the period. A product with less cover than `stats.reorder.below_days`
 * should be ordered, and the suggestion is what brings it to `stats.reorder.target_days` of cover.
 * The value is how many products need an order. Decision it supports: what to order and how much.
 */
final class DaysOfCover extends RowsIndicator
{
    public function __construct(private readonly ProductFigures $figures) {}

    public function key(): string
    {
        return 'days_of_cover';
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
            ['key' => 'product', 'format' => 'text'], ['key' => 'stock', 'format' => 'number'], ['key' => 'per_day', 'format' => 'number'],
            ['key' => 'cover_days', 'format' => 'number'], ['key' => 'suggested_order', 'format' => 'number'],
        ];
    }

    protected function compute(Period $period): array
    {
        $products = $this->figures->products();
        $stock = [];
        foreach ($this->figures->stockAt($period->to) as $batch) {
            $stock[$batch->product_id] = ($stock[$batch->product_id] ?? BigDecimal::zero())->plus($batch->quantity);
        }
        $below = (int) config('stats.reorder.below_days', 15);
        $target = (int) config('stats.reorder.target_days', 30);

        $rows = [];
        foreach ($this->figures->sold($period) as $productId => $sold) {
            $perDay = BigDecimal::of($sold['quantity'])->dividedBy($period->days(), 3, RoundingMode::HalfUp);
            if (! $perDay->isPositive() || ! isset($products[$productId])) {
                continue; // Nothing sold: there is no pace to project.
            }
            $held = $stock[$productId] ?? BigDecimal::zero();
            $cover = $held->dividedBy($perDay, 1, RoundingMode::HalfUp);
            if (! $cover->isLessThan($below)) {
                continue;
            }
            $order = $perDay->multipliedBy($target)->minus($held)->toScale(0, RoundingMode::Ceiling);
            $rows[] = [
                'product' => $products[$productId]->name, 'stock' => (string) $held->toScale(3, RoundingMode::HalfUp),
                'per_day' => (string) $perDay, 'cover_days' => (string) $cover, 'suggested_order' => (string) $order,
            ];
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($a['cover_days'])->compareTo($b['cover_days']));

        return ['value' => (string) count($rows), 'rows' => $rows];
    }
}
