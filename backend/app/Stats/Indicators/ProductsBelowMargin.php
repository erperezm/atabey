<?php

namespace App\Stats\Indicators;

use App\Stats\Period;
use App\Stats\ProductFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 1: products selling below the target margin (ATB-14.3). The value is how many; the
 * rows give each product's real margin in the period against the one the project (or the product)
 * aims for. Decision it supports: raise the price or renegotiate the cost.
 */
final class ProductsBelowMargin extends RowsIndicator
{
    public function __construct(private readonly ProductFigures $figures) {}

    public function key(): string
    {
        return 'products_below_margin';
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
            ['key' => 'product', 'format' => 'text'], ['key' => 'net', 'format' => 'money'], ['key' => 'cost', 'format' => 'money'],
            ['key' => 'margin', 'format' => 'percent'], ['key' => 'target', 'format' => 'percent'],
        ];
    }

    protected function compute(Period $period): array
    {
        $products = $this->figures->products();
        $rows = [];
        foreach ($this->figures->sold($period) as $productId => $sold) {
            $net = BigDecimal::of($sold['net']);
            if (! $net->isPositive() || ! isset($products[$productId])) {
                continue;
            }
            $margin = $net->minus($sold['cost'])->multipliedBy(100)->dividedBy($net, 2, RoundingMode::HalfUp);
            $target = $this->figures->targetMargin($products[$productId]);
            if ($margin->isLessThan($target)) {
                $rows[] = [
                    'product' => $products[$productId]->name, 'net' => (string) $net->toScale(2, RoundingMode::HalfUp),
                    'cost' => (string) BigDecimal::of($sold['cost'])->toScale(2, RoundingMode::HalfUp),
                    'margin' => (string) $margin, 'target' => (string) $target, 'gap' => $target->minus($margin),
                ];
            }
        }

        // The ones furthest from their target first.
        usort($rows, fn (array $a, array $b): int => $b['gap']->compareTo($a['gap']));
        $rows = array_map(function (array $row): array {
            unset($row['gap']);

            return $row;
        }, $rows);

        return ['value' => (string) count($rows), 'rows' => $rows];
    }
}
