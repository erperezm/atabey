<?php

namespace Tests\Unit\Purchasing;

use App\Purchasing\CostProrater;
use Brick\Math\BigDecimal;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Sharing an amount among lines without losing a cent (ATB-5.4). */
class CostProraterTest extends TestCase
{
    public function test_it_shares_in_proportion_to_the_weights(): void
    {
        $this->assertSame(['250.00', '750.00'], CostProrater::split('1000.00', ['1', '3']));
        $this->assertSame(['400.00', '600.00'], CostProrater::split('1000', ['40.00', '60.00']));
    }

    public function test_the_last_line_takes_the_rounding_so_the_parts_add_up(): void
    {
        $parts = CostProrater::split('100.00', ['1', '1', '1']);

        $this->assertSame(['33.33', '33.33', '33.34'], $parts);
        $this->assertSame('100.00', (string) BigDecimal::sum(...$parts)->toScale(2));
    }

    public function test_uneven_weights_still_add_up(): void
    {
        $parts = CostProrater::split('10.00', ['0.333', '0.333', '7.001', '12.5']);

        $this->assertSame('10.00', (string) BigDecimal::sum(...$parts)->toScale(2));
    }

    public function test_a_line_with_no_weight_gets_nothing(): void
    {
        $this->assertSame(['0.00', '500.00', '0.00'], CostProrater::split('500.00', ['0', '2', '0']));
    }

    public function test_nothing_to_share_gives_zeros_even_without_weights(): void
    {
        $this->assertSame(['0.00', '0.00'], CostProrater::split('0.00', ['0', '0']));
        $this->assertSame([], CostProrater::split('10.00', []));
    }

    public function test_weights_that_add_up_to_zero_cannot_share_money(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CostProrater::split('10.00', ['0', '0']);
    }
}
