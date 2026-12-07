<?php

namespace Tests\Unit\Money;

use App\Money\Currency;
use App\Money\Money;
use App\Money\Scale;
use Brick\Math\Exception\NumberFormatException;
use Brick\Math\Exception\RoundingNecessaryException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    private function usd(string $amount): Money
    {
        return Money::of($amount, Currency::USD);
    }

    public function test_decimal_math_is_exact_where_floats_are_not(): void
    {
        $this->assertSame('0.30', $this->usd('0.1')->plus($this->usd('0.2'))->amount());
        $this->assertNotSame(0.3, 0.1 + 0.2);
    }

    public function test_plus_and_minus_keep_the_currency(): void
    {
        $result = $this->usd('10.50')->plus($this->usd('2.25'))->minus($this->usd('1.00'));

        $this->assertSame('11.75', $result->amount());
        $this->assertSame(Currency::USD, $result->currency);
    }

    public function test_money_is_immutable(): void
    {
        $price = $this->usd('10.00');
        $price->plus($this->usd('5.00'));

        $this->assertSame('10.00', $price->amount());
    }

    public function test_it_refuses_to_mix_currencies(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->usd('1.00')->plus(Money::of('1.00', Currency::DOP));
    }

    public function test_comparing_different_currencies_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->usd('1.00')->compareTo(Money::of('1.00', Currency::DOP));
    }

    public function test_times_keeps_every_decimal_until_rounded(): void
    {
        $line = $this->usd('19.99')->times('3.333');

        $this->assertSame('66.62667', (string) $line->toBigDecimal());
        $this->assertSame('66.63', $line->rounded()->amount());
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function roundingCases(): array
    {
        return [
            'half goes up' => ['1.005', 2, '1.01'],
            'below half goes down' => ['1.004', 2, '1.00'],
            'negative half goes away from zero' => ['-1.005', 2, '-1.01'],
            'more decimals' => ['2.00005', 4, '2.0001'],
            'already exact' => ['3.10', 2, '3.10'],
            'integer scale' => ['2.5', 0, '3'],
        ];
    }

    #[DataProvider('roundingCases')]
    public function test_rounding_is_half_up(string $amount, int $scale, string $expected): void
    {
        $this->assertSame($expected, $this->usd($amount)->rounded($scale)->amount($scale));
    }

    public function test_division_rounds_half_up_to_the_requested_scale(): void
    {
        $this->assertSame('8.5671', $this->usd('59.97')->dividedBy('7', Scale::UNIT)->amount(Scale::UNIT));
        $this->assertSame('3.33', $this->usd('10')->dividedBy('3', 2)->amount());
        $this->assertSame('0.67', $this->usd('2')->dividedBy('3', 2)->amount());
    }

    public function test_dividing_by_zero_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->usd('1.00')->dividedBy('0.000');
    }

    public function test_amount_never_rounds_silently(): void
    {
        $this->expectException(RoundingNecessaryException::class);

        $this->usd('1.005')->amount(2);
    }

    public function test_amount_pads_with_zeros_to_the_requested_scale(): void
    {
        $this->assertSame('5.0000', $this->usd('5')->amount(Scale::UNIT));
    }

    public function test_floats_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::of(0.1, Currency::USD);
    }

    public function test_floats_are_refused_as_factors_and_divisors_too(): void
    {
        $failures = 0;
        foreach ([fn () => $this->usd('1')->times(1.5), fn () => $this->usd('1')->dividedBy(0.5)] as $call) {
            try {
                $call();
            } catch (InvalidArgumentException) {
                $failures++;
            }
        }

        $this->assertSame(2, $failures);
    }

    public function test_text_that_is_not_a_number_is_refused(): void
    {
        $this->expectException(NumberFormatException::class);

        $this->usd('12,50');
    }

    public function test_equality_ignores_the_scale_but_not_the_currency(): void
    {
        $this->assertTrue($this->usd('1.5')->equals($this->usd('1.50')));
        $this->assertFalse($this->usd('1.5')->equals(Money::of('1.5', Currency::DOP)));
    }

    public function test_comparison_and_sign(): void
    {
        $this->assertSame(-1, $this->usd('1')->compareTo($this->usd('2')));
        $this->assertSame(0, $this->usd('2.0')->compareTo($this->usd('2.00')));
        $this->assertSame(1, $this->usd('3')->compareTo($this->usd('2')));
        $this->assertTrue($this->usd('-0.01')->isNegative());
        $this->assertTrue(Money::zero(Currency::DOP)->isZero());
        $this->assertSame('0.00', Money::zero(Currency::DOP)->amount());
        $this->assertSame('-4.50', $this->usd('4.50')->negated()->amount());
    }

    public function test_it_prints_the_currency_and_the_amount(): void
    {
        $this->assertSame('USD 12.50', (string) $this->usd('12.50'));
        $this->assertSame('US$', Currency::USD->symbol());
        $this->assertSame('RD$', Currency::DOP->symbol());
    }
}
