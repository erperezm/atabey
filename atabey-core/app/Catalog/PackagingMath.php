<?php

namespace App\Catalog;

use App\Money\Scale;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Converts between the base unit of a product and its packagings (ATB-3.6).
 *
 * Stock is always kept in the base unit (a 100 ml bottle); a packaging only says how many base
 * units it holds (a box is 10 bottles). Everything is decimal text with the quantity scale
 * (3 places), rounding half-up only where a division makes it necessary, never a float.
 */
final class PackagingMath
{
    /** How many base units `$count` packagings hold: 3 boxes of 10 are 30 bottles. */
    public static function toBase(string $count, string $factor): string
    {
        return (string) BigDecimal::of($count)
            ->multipliedBy(self::positive($factor))
            ->toScale(Scale::QUANTITY, RoundingMode::HalfUp);
    }

    /** How many packagings a base quantity makes, as a decimal: 25 bottles are 2.5 boxes. */
    public static function fromBase(string $baseQuantity, string $factor): string
    {
        return (string) BigDecimal::of($baseQuantity)
            ->dividedBy(self::positive($factor), Scale::QUANTITY, RoundingMode::HalfUp);
    }

    /**
     * A base quantity as whole packagings plus what is left, largest packaging first:
     * 234 bottles with a box of 10 are 23 boxes and 4 bottles.
     *
     * @param  list<array{name: string, factor: string}>  $packagings
     * @return array{parts: list<array{name: string, factor: string, count: int}>, remainder: string}
     */
    public static function breakdown(string $baseQuantity, array $packagings): array
    {
        $left = BigDecimal::of($baseQuantity);

        if ($left->isNegative()) {
            throw new InvalidArgumentException('A stock quantity cannot be negative.');
        }

        usort($packagings, fn (array $a, array $b): int => BigDecimal::of($b['factor'])->compareTo($a['factor']));

        $parts = [];
        foreach ($packagings as $packaging) {
            $factor = self::positive($packaging['factor']);
            $count = $left->dividedBy($factor, 0, RoundingMode::Down);

            if (! $count->isZero()) {
                $parts[] = ['name' => $packaging['name'], 'factor' => (string) $factor, 'count' => $count->toInt()];
                $left = $left->minus($count->multipliedBy($factor));
            }
        }

        return ['parts' => $parts, 'remainder' => (string) $left->toScale(Scale::QUANTITY, RoundingMode::HalfUp)];
    }

    private static function positive(string $factor): BigDecimal
    {
        $value = BigDecimal::of($factor);

        if (! $value->isPositive()) {
            throw new InvalidArgumentException('A conversion factor must be greater than zero.');
        }

        return $value;
    }
}
