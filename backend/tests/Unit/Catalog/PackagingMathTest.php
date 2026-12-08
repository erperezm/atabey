<?php

namespace Tests\Unit\Catalog;

use App\Catalog\PackagingMath;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Conversions between the base unit and packagings, and their rounding (ATB-3.6). */
class PackagingMathTest extends TestCase
{
    public function test_packagings_become_base_units_exactly(): void
    {
        $this->assertSame('30.000', PackagingMath::toBase('3', '10'));
        $this->assertSame('12.500', PackagingMath::toBase('2.5', '5'));
        $this->assertSame('0.333', PackagingMath::toBase('1', '0.3333')); // rounded half-up to 3 places
    }

    public function test_base_units_become_packagings_rounded_half_up(): void
    {
        $this->assertSame('2.500', PackagingMath::fromBase('25', '10'));
        $this->assertSame('0.333', PackagingMath::fromBase('1', '3'));
        $this->assertSame('0.667', PackagingMath::fromBase('2', '3'));
        $this->assertSame('0.001', PackagingMath::fromBase('0.0005', '1')); // half goes up
    }

    public function test_a_box_and_leftover_bottles(): void
    {
        $result = PackagingMath::breakdown('234', [['name' => 'Box', 'factor' => '10']]);

        $this->assertSame([['name' => 'Box', 'factor' => '10', 'count' => 23]], $result['parts']);
        $this->assertSame('4.000', $result['remainder']);
    }

    public function test_the_largest_packaging_is_used_first_whatever_the_order_given(): void
    {
        $result = PackagingMath::breakdown('1234', [
            ['name' => 'Box', 'factor' => '10'],
            ['name' => 'Pallet', 'factor' => '500'],
        ]);

        $this->assertSame(['Pallet', 'Box'], array_column($result['parts'], 'name'));
        $this->assertSame([2, 23], array_column($result['parts'], 'count'));
        $this->assertSame('4.000', $result['remainder']);
    }

    public function test_packagings_that_do_not_fit_are_left_out(): void
    {
        $result = PackagingMath::breakdown('7', [['name' => 'Box', 'factor' => '10']]);

        $this->assertSame([], $result['parts']);
        $this->assertSame('7.000', $result['remainder']);
    }

    public function test_an_exact_multiple_leaves_nothing(): void
    {
        $result = PackagingMath::breakdown('500', [['name' => 'Pallet', 'factor' => '500']]);

        $this->assertSame(1, $result['parts'][0]['count']);
        $this->assertSame('0.000', $result['remainder']);
    }

    public function test_decimal_quantities_keep_their_leftover(): void
    {
        $result = PackagingMath::breakdown('23.250', [['name' => 'Bag', 'factor' => '5']]);

        $this->assertSame(4, $result['parts'][0]['count']);
        $this->assertSame('3.250', $result['remainder']);
    }

    public function test_without_packagings_everything_is_left_over(): void
    {
        $this->assertSame(['parts' => [], 'remainder' => '12.000'], PackagingMath::breakdown('12', []));
    }

    public function test_a_negative_quantity_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PackagingMath::breakdown('-1', []);
    }

    public function test_a_factor_of_zero_or_less_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PackagingMath::toBase('1', '0');
    }
}
