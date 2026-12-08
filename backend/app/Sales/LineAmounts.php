<?php

namespace App\Sales;

use App\Money\Scale;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The money of one sale line (ATB-8.1). The discount is taken off the price the customer sees,
 * before ITBIS is worked out, so ITBIS is charged only on what is really paid.
 *
 * When the project publishes prices with ITBIS included, the customer pays exactly the published
 * price times the quantity less the discount, and the ITBIS is taken out of that amount: no cent
 * appears or disappears because of rounding. Every amount is rounded to cents once, per line.
 */
final class LineAmounts
{
    /**
     * @param  string  $price  Price of one package (or base unit) as the project publishes it
     * @param  string  $quantity  How many packages (or base units)
     * @param  string  $discountPercent  0 to 100
     * @param  string  $rate  ITBIS percent, such as '18'
     * @return array{discount: string, net: string, itbis: string, total: string}
     */
    public function of(string $price, string $quantity, string $discountPercent, bool $includesItbis, string $rate, bool $applies): array
    {
        $gross = $this->cents(BigDecimal::of($price)->multipliedBy($quantity));
        $discount = $this->cents($gross->multipliedBy($discountPercent)->dividedBy(100, 8, RoundingMode::HalfUp));
        $afterDiscount = $gross->minus($discount);
        $factor = BigDecimal::one()->plus(BigDecimal::of($rate)->dividedBy(100, 8, RoundingMode::HalfUp));

        if (! $applies) {
            $net = $afterDiscount;
            $itbis = BigDecimal::zero()->toScale(Scale::TOTAL);
        } elseif ($includesItbis) {
            $net = $afterDiscount->dividedBy($factor, Scale::TOTAL, RoundingMode::HalfUp);
            $itbis = $afterDiscount->minus($net);
        } else {
            $net = $afterDiscount;
            $itbis = $this->cents($net->multipliedBy($factor->minus(1)));
        }

        return [
            'discount' => (string) $discount,
            'net' => (string) $net,
            'itbis' => (string) $itbis,
            'total' => (string) $net->plus($itbis),
        ];
    }

    private function cents(BigDecimal $value): BigDecimal
    {
        return $value->toScale(Scale::TOTAL, RoundingMode::HalfUp);
    }
}
