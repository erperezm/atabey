<?php

namespace App\Money;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use Stringable;

/**
 * An amount of money in one currency (ATB-0.10).
 *
 * Immutable, and backed by arbitrary-precision decimals, never floats: 0.1 + 0.2 is exactly 0.3.
 * The amount keeps the scale you give it, so a unit price can carry 4 decimals and a total 2.
 * Rounding only happens when you ask for it, always half-up (the usual commercial rounding).
 *
 *     $total = Money::of('19.99', Currency::USD)->times('3');   // US$ 59.97
 *     $unit  = $total->dividedBy('7', Scale::UNIT);             // US$ 8.5671
 */
final readonly class Money implements Stringable
{
    private function __construct(private BigDecimal $amount, public Currency $currency) {}

    /**
     * @param  BigNumber|int|string|float  $amount  Decimal text such as '12.50'. A float throws: it
     *                                              is already inexact, so it must never reach money.
     */
    public static function of(BigNumber|int|string|float $amount, Currency $currency): self
    {
        return new self(BigDecimal::of(self::exact($amount)), $currency);
    }

    public static function zero(Currency $currency, int $scale = Scale::TOTAL): self
    {
        return new self(BigDecimal::zero()->toScale($scale), $currency);
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount->plus($other->amount), $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount->minus($other->amount), $this->currency);
    }

    /**
     * Multiplies by a quantity, rate or percentage factor. The result keeps every decimal;
     * call {@see self::rounded()} when it must fit a column.
     */
    public function times(BigNumber|int|string|float $factor): self
    {
        return new self($this->amount->multipliedBy(self::exact($factor)), $this->currency);
    }

    /**
     * Divides and rounds half-up to the given number of decimals.
     */
    public function dividedBy(BigNumber|int|string|float $divisor, int $scale = Scale::UNIT): self
    {
        $divisor = self::exact($divisor);

        if (BigDecimal::of($divisor)->isZero()) {
            throw new InvalidArgumentException('Cannot divide money by zero.');
        }

        return new self($this->amount->dividedBy($divisor, $scale, RoundingMode::HalfUp), $this->currency);
    }

    public function negated(): self
    {
        return new self($this->amount->negated(), $this->currency);
    }

    /** Rounds half-up to the given number of decimals (2 by default, as stored in totals). */
    public function rounded(int $scale = Scale::TOTAL): self
    {
        return new self($this->amount->toScale($scale, RoundingMode::HalfUp), $this->currency);
    }

    /**
     * Converts to another currency with the exchange rate of the day, rounded half-up.
     *
     * @param  int  $scale  Decimals of the result
     */
    public function convertTo(Currency $target, ExchangeRate $rate, int $scale = Scale::TOTAL): self
    {
        return $rate->convert($this, $target, $scale);
    }

    public function isZero(): bool
    {
        return $this->amount->isZero();
    }

    public function isNegative(): bool
    {
        return $this->amount->isNegative();
    }

    /** -1, 0 or 1. Amounts in different currencies cannot be compared. */
    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amount->compareTo($other->amount);
    }

    /** Same currency and same value, whatever the scale ('1.5' equals '1.50'). */
    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->amount->isEqualTo($other->amount);
    }

    /**
     * The amount as text with a fixed number of decimals, ready for a DECIMAL column.
     * It never rounds: an amount with more decimals than asked for throws, so data is
     * never silently lost. Round first with {@see self::rounded()}.
     */
    public function amount(int $scale = Scale::TOTAL): string
    {
        return (string) $this->amount->toScale($scale, RoundingMode::Unnecessary);
    }

    public function toBigDecimal(): BigDecimal
    {
        return $this->amount;
    }

    public function __toString(): string
    {
        return $this->currency->value.' '.$this->amount;
    }

    /** Refuses floats (PHP would otherwise truncate them to int silently). */
    private static function exact(BigNumber|int|string|float $value): BigNumber|int|string
    {
        if (is_float($value)) {
            throw new InvalidArgumentException('Use a decimal string, not a float, for money and factors.');
        }

        return $value;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Cannot mix {$this->currency->value} and {$other->currency->value} without converting.",
            );
        }
    }
}
