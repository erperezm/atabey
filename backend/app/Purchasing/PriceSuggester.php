<?php

namespace App\Purchasing;

use App\Money\Scale;
use App\Projects\ProfitMethod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The sale price a cost suggests (ATB-2.6): with margin the percent is a share of the price, with
 * markup it is added on top of the cost. ITBIS is not included; it is shown apart.
 */
final class PriceSuggester
{
    /**
     * @param  string  $cost  Cost of one unit, in pesos
     * @param  string  $percent  The profit percent, 0 or more (below 100 for margin)
     * @return array{price: string, margin: string} The price of one unit and the percent of it that is profit
     */
    public function suggest(string $cost, string $percent, ProfitMethod $method): array
    {
        $cost = BigDecimal::of($cost);
        $fraction = BigDecimal::of($percent)->dividedBy(100, 6, RoundingMode::HalfUp);

        $price = match ($method) {
            // A margin of 100% or more would need an endless price; the cost is the best answer.
            ProfitMethod::Margin => $fraction->isLessThan(1)
                ? $cost->dividedBy(BigDecimal::one()->minus($fraction), Scale::UNIT, RoundingMode::HalfUp)
                : $cost,
            ProfitMethod::Markup => $cost->multipliedBy(BigDecimal::one()->plus($fraction))->toScale(Scale::UNIT, RoundingMode::HalfUp),
        };
        $margin = $price->isPositive()
            ? $price->minus($cost)->multipliedBy(100)->dividedBy($price, 2, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale(2);

        return ['price' => (string) $price->toScale(Scale::UNIT), 'margin' => (string) $margin];
    }
}
