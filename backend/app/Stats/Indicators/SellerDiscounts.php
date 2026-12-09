<?php

namespace App\Stats\Indicators;

use App\Stats\Period;
use App\Stats\SellerFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 12: average discount per seller and the margin it costs (ATB-14.5). The discount is
 * a percent of what the goods were priced at (the subtotal plus the discount). The margin it
 * costs is the points of margin lost: the margin the sales would have had without discounts
 * minus the margin they had. The value is the average discount of all the sellers. Decision it
 * supports: discount limits.
 */
final class SellerDiscounts extends RowsIndicator
{
    public function __construct(private readonly SellerFigures $figures) {}

    public function key(): string
    {
        return 'seller_discounts';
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
            ['key' => 'seller', 'format' => 'text'], ['key' => 'discount', 'format' => 'money'], ['key' => 'average_discount', 'format' => 'percent'],
            ['key' => 'margin', 'format' => 'percent'], ['key' => 'margin_lost', 'format' => 'percent'],
        ];
    }

    protected function compute(Period $period): array
    {
        $names = $this->figures->names();
        $rows = [];
        $all = ['discount' => BigDecimal::zero(), 'list' => BigDecimal::zero()];
        foreach ($this->figures->sold($period) as $id => $row) {
            $discount = BigDecimal::of($row['discount']);
            $list = BigDecimal::of($row['subtotal'])->plus($discount);
            $all = ['discount' => $all['discount']->plus($discount), 'list' => $all['list']->plus($list)];
            if (! $discount->isPositive()) {
                continue;
            }
            $profit = BigDecimal::of($row['profit']);
            $margin = BigDecimal::of($row['subtotal'])->isPositive()
                ? $profit->multipliedBy(100)->dividedBy($row['subtotal'], 2, RoundingMode::HalfUp) : BigDecimal::zero();
            $marginWithoutDiscount = $profit->plus($discount)->multipliedBy(100)->dividedBy($list, 2, RoundingMode::HalfUp);
            $rows[] = [
                'seller' => $names[$id] ?? '#'.$id, 'discount' => (string) $discount->toScale(2, RoundingMode::HalfUp),
                'average_discount' => (string) $discount->multipliedBy(100)->dividedBy($list, 2, RoundingMode::HalfUp),
                'margin' => (string) $margin, 'margin_lost' => (string) $marginWithoutDiscount->minus($margin)->toScale(2, RoundingMode::HalfUp),
            ];
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($b['average_discount'])->compareTo($a['average_discount']));

        $average = $all['list']->isPositive() ? $all['discount']->multipliedBy(100)->dividedBy($all['list'], 2, RoundingMode::HalfUp) : BigDecimal::zero()->toScale(2);

        return ['value' => (string) $average, 'rows' => $rows];
    }
}
