<?php

namespace Tests\Unit\Pricing;

use App\Pricing\ItbisBreakdown;
use App\Pricing\ProfitCalculator;
use PHPUnit\Framework\TestCase;

/** ITBIS split and profit of a price (ATB-6.2 and ATB-6.3). */
class PricingCalculatorsTest extends TestCase
{
    public function test_a_price_without_itbis_gets_it_on_top(): void
    {
        $this->assertSame(['net' => '100.0000', 'itbis' => '18.0000', 'final' => '118.0000'], (new ItbisBreakdown)->of('100', false, '18', true));
    }

    public function test_a_price_with_itbis_is_split_into_net_and_tax(): void
    {
        $this->assertSame(['net' => '100.0000', 'itbis' => '18.0000', 'final' => '118.0000'], (new ItbisBreakdown)->of('118', true, '18', true));
        $this->assertSame(['net' => '84.7458', 'itbis' => '15.2542', 'final' => '100.0000'], (new ItbisBreakdown)->of('100', true, '18', true));
    }

    public function test_an_exempt_product_has_no_itbis_whatever_the_setting(): void
    {
        $this->assertSame(['net' => '100.0000', 'itbis' => '0.0000', 'final' => '100.0000'], (new ItbisBreakdown)->of('100', true, '18', false));
        $this->assertSame(['net' => '100.0000', 'itbis' => '0.0000', 'final' => '100.0000'], (new ItbisBreakdown)->of('100', false, '18', false));
    }

    public function test_profit_as_amount_margin_and_markup(): void
    {
        $profit = (new ProfitCalculator)->of('100', '70');

        $this->assertSame(['amount' => '30.0000', 'margin' => '30.00', 'markup' => '42.86', 'below_cost' => false], $profit);
    }

    public function test_a_price_below_cost_is_flagged(): void
    {
        $profit = (new ProfitCalculator)->of('80', '100');

        $this->assertTrue($profit['below_cost']);
        $this->assertSame('-20.0000', $profit['amount']);
        $this->assertSame('-25.00', $profit['margin']);
    }

    public function test_a_zero_price_or_cost_gives_no_percentage(): void
    {
        $this->assertNull((new ProfitCalculator)->of('0', '10')['margin']);
        $this->assertNull((new ProfitCalculator)->of('10', '0')['markup']);
    }
}
