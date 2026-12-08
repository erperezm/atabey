<?php

namespace App\Pricing;

use App\Money\Scale;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What a price earns over a cost (ATB-6.3): the amount, the margin (share of the price) and the
 * markup (share of the cost). The price is the one without ITBIS: the tax is not the seller's.
 */
final class ProfitCalculator
{
    /**
     * @return array{amount: string, margin: string|null, markup: string|null, below_cost: bool}
     */
    public function of(string $netPrice, string $cost): array
    {
        $price = BigDecimal::of($netPrice);
        $cost = BigDecimal::of($cost);
        $amount = $price->minus($cost);

        return [
            'amount' => (string) $amount->toScale(Scale::UNIT, RoundingMode::HalfUp),
            // Percentages cannot be worked out from a zero price or a zero cost.
            'margin' => $price->isPositive() ? (string) $amount->multipliedBy(100)->dividedBy($price, 2, RoundingMode::HalfUp) : null,
            'markup' => $cost->isPositive() ? (string) $amount->multipliedBy(100)->dividedBy($cost, 2, RoundingMode::HalfUp) : null,
            'below_cost' => $amount->isNegative(),
        ];
    }
}
