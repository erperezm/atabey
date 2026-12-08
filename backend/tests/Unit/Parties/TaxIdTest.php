<?php

namespace Tests\Unit\Parties;

use App\Parties\TaxId;
use PHPUnit\Framework\TestCase;

/** Cédula and RNC: format and check digit (ATB-4.1). Every sample is worked out by hand. */
class TaxIdTest extends TestCase
{
    public function test_a_cedula_with_the_right_check_digit_is_valid(): void
    {
        // 0010000000: weights 1,2,1,2… give 0,0,1,0,… so the sum is 1 and the check digit is 9.
        $this->assertTrue(TaxId::isValid(TaxId::CEDULA, '00100000009'));
        // 1234567890: 1+4+3+8+5+3 (12 counts as 1+2)+7+7 (16 counts as 1+6)+9+0 = 47, so the digit is 3.
        $this->assertTrue(TaxId::isValid(TaxId::CEDULA, '12345678903'));
    }

    public function test_a_cedula_with_a_wrong_check_digit_is_refused(): void
    {
        $this->assertFalse(TaxId::isValid(TaxId::CEDULA, '00100000001'));
        $this->assertFalse(TaxId::isValid(TaxId::CEDULA, '12345678901'));
    }

    public function test_an_rnc_with_the_right_check_digit_is_valid(): void
    {
        // 13123456 weighted by 7,9,8,6,5,4,3,2 = 112; 112 mod 11 = 2, so the digit is 11 - 2 = 9.
        $this->assertTrue(TaxId::isValid(TaxId::RNC, '131234569'));
        // 40000000 = 28; 28 mod 11 = 6, so the digit is 5.
        $this->assertTrue(TaxId::isValid(TaxId::RNC, '400000005'));
    }

    public function test_an_rnc_remainder_of_one_gives_a_check_digit_of_one(): void
    {
        // 10101010 = 7 + 8 + 5 + 3 = 23; 23 mod 11 = 1.
        $this->assertTrue(TaxId::isValid(TaxId::RNC, '101010101'));
        $this->assertSame(1, TaxId::checkDigit(TaxId::RNC, '10101010'));
    }

    public function test_an_rnc_remainder_of_zero_gives_a_check_digit_of_two(): void
    {
        // 01000001 = 9 + 2 = 11; 11 mod 11 = 0.
        $this->assertTrue(TaxId::isValid(TaxId::RNC, '010000012'));
        $this->assertSame(2, TaxId::checkDigit(TaxId::RNC, '01000001'));
    }

    public function test_an_rnc_with_a_wrong_check_digit_is_refused(): void
    {
        $this->assertFalse(TaxId::isValid(TaxId::RNC, '131234560'));
        $this->assertFalse(TaxId::isValid(TaxId::RNC, '101010100'));
    }

    public function test_exactly_one_check_digit_completes_any_number(): void
    {
        foreach ([TaxId::CEDULA => '0123456789', TaxId::RNC => '13123456'] as $type => $body) {
            $accepted = array_filter(range(0, 9), fn (int $digit): bool => TaxId::isValid($type, $body.$digit));

            $this->assertCount(1, $accepted, $type);
        }
    }

    public function test_the_length_decides_what_the_number_can_be(): void
    {
        $this->assertFalse(TaxId::isValid(TaxId::CEDULA, '131234569')); // an RNC is not a cédula
        $this->assertFalse(TaxId::isValid(TaxId::RNC, '00100000009'));  // and a cédula is not an RNC
        $this->assertFalse(TaxId::isValid(TaxId::RNC, '13123456'));     // too short
        $this->assertFalse(TaxId::isValid(TaxId::RNC, ''));
        $this->assertFalse(TaxId::isValid('passport', '123456789'));
    }

    public function test_dashes_and_spaces_are_ignored(): void
    {
        $this->assertSame('00100000009', TaxId::normalize('001-0000000-9'));
        $this->assertTrue(TaxId::isValid(TaxId::CEDULA, '001-0000000-9'));
        $this->assertTrue(TaxId::isValid(TaxId::RNC, ' 1-31-23456-9 '));
    }

    public function test_letters_are_dropped_and_leave_too_few_digits(): void
    {
        $this->assertFalse(TaxId::isValid(TaxId::RNC, '13ABC4569'));
    }
}
