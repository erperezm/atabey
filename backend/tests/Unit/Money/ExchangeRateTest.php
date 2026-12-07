<?php

namespace Tests\Unit\Money;

use App\Money\Currency;
use App\Money\ExchangeRate;
use App\Money\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExchangeRateTest extends TestCase
{
    public function test_usd_to_dop_multiplies_and_rounds_half_up(): void
    {
        $rate = new ExchangeRate('58.755555');

        $pesos = Money::of('10.00', Currency::USD)->convertTo(Currency::DOP, $rate);

        $this->assertSame('587.56', $pesos->amount());
        $this->assertSame(Currency::DOP, $pesos->currency);
    }

    public function test_dop_to_usd_divides_and_rounds_half_up(): void
    {
        $rate = new ExchangeRate('58.75');

        $dollars = Money::of('1000.00', Currency::DOP)->convertTo(Currency::USD, $rate);

        $this->assertSame('17.02', $dollars->amount());
        $this->assertSame(Currency::USD, $dollars->currency);
    }

    public function test_converting_to_the_same_currency_only_rounds(): void
    {
        $rate = new ExchangeRate('58.75');

        $this->assertSame('1.01', Money::of('1.005', Currency::DOP)->convertTo(Currency::DOP, $rate)->amount());
    }

    public function test_conversion_can_keep_more_decimals_for_unit_prices(): void
    {
        $rate = new ExchangeRate('58.75');

        $unit = Money::of('0.1234', Currency::USD)->convertTo(Currency::DOP, $rate, 4);

        $this->assertSame('7.2498', $unit->amount(4));
    }

    public function test_a_round_trip_may_lose_cents_but_never_more_than_rounding(): void
    {
        $rate = new ExchangeRate('58.75');
        $start = Money::of('100.00', Currency::USD);

        $back = $start->convertTo(Currency::DOP, $rate)->convertTo(Currency::USD, $rate);

        $this->assertTrue($back->equals($start));
    }

    public function test_the_rate_is_kept_with_six_decimals_like_the_database_column(): void
    {
        $this->assertSame('58.750000', (new ExchangeRate('58.75'))->value());
        $this->assertSame('58.123457', (new ExchangeRate('58.1234565'))->value());
        $this->assertSame('60.000000', (new ExchangeRate(60))->value());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidRates(): array
    {
        return ['zero' => ['0'], 'negative' => ['-58.75'], 'rounds to zero' => ['0.0000001']];
    }

    #[DataProvider('invalidRates')]
    public function test_a_rate_must_be_positive(string $rate): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ExchangeRate($rate);
    }
}
