<?php

namespace Tests\Unit\Purchasing;

use App\Projects\ProfitMethod;
use App\Purchasing\PriceSuggester;
use PHPUnit\Framework\TestCase;

/** The price a cost suggests, by margin or by markup (ATB-5.5). */
class PriceSuggesterTest extends TestCase
{
    public function test_a_margin_is_a_share_of_the_price(): void
    {
        $suggestion = (new PriceSuggester)->suggest('75.0000', '25.00', ProfitMethod::Margin);

        $this->assertSame('100.0000', $suggestion['price']);
        $this->assertSame('25.00', $suggestion['margin']);
    }

    public function test_a_markup_is_added_on_top_of_the_cost(): void
    {
        $suggestion = (new PriceSuggester)->suggest('80.0000', '25.00', ProfitMethod::Markup);

        $this->assertSame('100.0000', $suggestion['price']);
        // 25% over the cost leaves 20% of the price as profit.
        $this->assertSame('20.00', $suggestion['margin']);
    }

    public function test_the_price_is_rounded_to_four_decimals(): void
    {
        // 10 / (1 - 0.3333) = 14.99925...
        $this->assertSame('14.9993', (new PriceSuggester)->suggest('10.0000', '33.33', ProfitMethod::Margin)['price']);
    }

    public function test_a_margin_of_100_or_more_keeps_the_cost(): void
    {
        $suggestion = (new PriceSuggester)->suggest('12.5000', '100.00', ProfitMethod::Margin);

        $this->assertSame('12.5000', $suggestion['price']);
        $this->assertSame('0.00', $suggestion['margin']);
    }

    public function test_a_free_item_suggests_nothing(): void
    {
        $suggestion = (new PriceSuggester)->suggest('0.0000', '30.00', ProfitMethod::Margin);

        $this->assertSame(['price' => '0.0000', 'margin' => '0.00'], $suggestion);
    }
}
