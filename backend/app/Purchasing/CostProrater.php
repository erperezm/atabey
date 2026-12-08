<?php

namespace App\Purchasing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Shares an amount among lines in proportion to their weights (ATB-5.4). Every part is rounded
 * to cents and the last line takes what is left, so the parts always add up to the amount.
 */
final class CostProrater
{
    /**
     * @param  string  $total  The amount to share, in pesos
     * @param  list<string>  $weights  One per line: units, value, kilograms or percent
     * @return list<string> The part of each line, in the same order
     */
    public static function split(string $total, array $weights): array
    {
        $amount = BigDecimal::of($total);
        if ($weights === []) {
            return [];
        }
        if ($amount->isZero()) {
            return array_map(fn () => '0.00', $weights);
        }

        $sum = BigDecimal::zero();
        foreach ($weights as $weight) {
            $sum = $sum->plus($weight);
        }
        if (! $sum->isPositive()) {
            throw new InvalidArgumentException('The weights to prorate by add up to zero.');
        }

        $parts = [];
        $given = BigDecimal::zero();
        $last = count($weights) - 1;
        foreach ($weights as $i => $weight) {
            $part = $i === $last
                ? $amount->minus($given)
                : $amount->multipliedBy($weight)->dividedBy($sum, 2, RoundingMode::HalfUp);
            $given = $given->plus($part);
            $parts[] = (string) $part->toScale(2);
        }

        return $parts;
    }
}
