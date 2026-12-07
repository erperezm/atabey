<?php

namespace App\Money;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * How many Dominican pesos one US dollar costs on a given day (ATB-0.10).
 *
 * The platform administrator sets it daily (ATB-2.7). Every document stores the rate it used,
 * with {@see Scale::RATE} decimals, so old documents never change when the rate does.
 */
final readonly class ExchangeRate
{
    private BigDecimal $dopPerUsd;

    /**
     * @param  string|int|BigDecimal  $dopPerUsd  For example '58.750000'. Must be greater than zero.
     */
    public function __construct(string|int|BigDecimal $dopPerUsd)
    {
        // Keep exactly what is stored in the database, then check it: a rate that rounds to
        // zero would divide by zero.
        $rate = BigDecimal::of($dopPerUsd)->toScale(Scale::RATE, RoundingMode::HalfUp);

        if (! $rate->isPositive()) {
            throw new InvalidArgumentException('The exchange rate must be greater than zero.');
        }

        $this->dopPerUsd = $rate;
    }

    /** The rate as text for a DECIMAL(15,6) column. */
    public function value(): string
    {
        return (string) $this->dopPerUsd;
    }

    /**
     * Converts an amount to the target currency. Same currency returns the amount rounded.
     */
    public function convert(Money $money, Currency $target, int $scale = Scale::TOTAL): Money
    {
        if ($money->currency === $target) {
            return $money->rounded($scale);
        }

        $amount = $money->toBigDecimal();

        $converted = match ($money->currency) {
            Currency::USD => $amount->multipliedBy($this->dopPerUsd)->toScale($scale, RoundingMode::HalfUp),
            Currency::DOP => $amount->dividedBy($this->dopPerUsd, $scale, RoundingMode::HalfUp),
        };

        return Money::of($converted, $target);
    }
}
