<?php

namespace Tests\Unit\Sales;

use App\Sales\LineAmounts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The money of a sale line: discount before ITBIS, rounded to cents once (ATB-8.1). */
class LineAmountsTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool, 4: bool, 5: array<string, string>}>
     */
    public static function cases(): array
    {
        return [
            'price without itbis' => ['100.0000', '2', '0', false, true, ['discount' => '0.00', 'net' => '200.00', 'itbis' => '36.00', 'total' => '236.00']],
            'discount comes off before itbis' => ['100.0000', '2', '10', false, true, ['discount' => '20.00', 'net' => '180.00', 'itbis' => '32.40', 'total' => '212.40']],
            'published price with itbis keeps the customer total exact' => ['100.0000', '1', '0', true, true, ['discount' => '0.00', 'net' => '84.75', 'itbis' => '15.25', 'total' => '100.00']],
            'discount on a price with itbis' => ['118.0000', '3', '5', true, true, ['discount' => '17.70', 'net' => '285.00', 'itbis' => '51.30', 'total' => '336.30']],
            'exempt product pays no itbis' => ['50.0000', '3', '0', true, false, ['discount' => '0.00', 'net' => '150.00', 'itbis' => '0.00', 'total' => '150.00']],
            'fractions round to cents once' => ['3.3333', '3', '0', false, true, ['discount' => '0.00', 'net' => '10.00', 'itbis' => '1.80', 'total' => '11.80']],
            'full discount' => ['40.0000', '1', '100', false, true, ['discount' => '40.00', 'net' => '0.00', 'itbis' => '0.00', 'total' => '0.00']],
        ];
    }

    /**
     * @param  array<string, string>  $expected
     */
    #[DataProvider('cases')]
    public function test_it_works_out_the_line(string $price, string $quantity, string $discount, bool $includes, bool $applies, array $expected): void
    {
        $this->assertSame($expected, (new LineAmounts)->of($price, $quantity, $discount, $includes, '18', $applies));
    }
}
