<?php

namespace App\Pricing;

use App\Money\Scale;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Splits a price into what the seller keeps, the ITBIS and what the customer pays (ATB-6.2).
 * The published price may already include ITBIS (the project chooses). A product exempt from ITBIS
 * has none, whatever the choice.
 */
final class ItbisBreakdown
{
    /**
     * @param  string  $price  The price as published, of one unit
     * @param  string  $rate  ITBIS percent, such as '18'
     * @return array{net: string, itbis: string, final: string}
     */
    public function of(string $price, bool $includesItbis, string $rate, bool $applies): array
    {
        $price = BigDecimal::of($price)->toScale(Scale::UNIT, RoundingMode::HalfUp);

        if (! $applies) {
            return ['net' => (string) $price, 'itbis' => (string) BigDecimal::zero()->toScale(Scale::UNIT), 'final' => (string) $price];
        }

        $factor = BigDecimal::one()->plus(BigDecimal::of($rate)->dividedBy(100, 8, RoundingMode::HalfUp));

        if ($includesItbis) {
            $net = $price->dividedBy($factor, Scale::UNIT, RoundingMode::HalfUp);

            return ['net' => (string) $net, 'itbis' => (string) $price->minus($net), 'final' => (string) $price];
        }

        $itbis = $price->multipliedBy($factor->minus(1))->toScale(Scale::UNIT, RoundingMode::HalfUp);

        return ['net' => (string) $price, 'itbis' => (string) $itbis, 'final' => (string) $price->plus($itbis)];
    }
}
