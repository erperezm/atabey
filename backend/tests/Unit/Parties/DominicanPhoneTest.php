<?php

namespace Tests\Unit\Parties;

use App\Parties\DominicanPhone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Phone numbers become +1809…, +1829… or +1849…; foreign ones need their `+` (ATB-4.2). */
class DominicanPhoneTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function valid(): array
    {
        return [
            'plain ten digits' => ['8095550101', '+18095550101'],
            'with dashes' => ['809-555-0101', '+18095550101'],
            'with parentheses and spaces' => ['(829) 555 0101', '+18295550101'],
            'with the country code' => ['1 849 555 0101', '+18495550101'],
            'with plus' => ['+1 809 555 0101', '+18095550101'],
            'outer spaces' => ['  809.555.0101  ', '+18095550101'],
            'foreign number with plus' => ['+34 612 345 678', '+34612345678'],
            'american number with plus' => ['+1 305 555 0100', '+13055550100'],
        ];
    }

    #[DataProvider('valid')]
    public function test_it_normalizes_valid_numbers(string $typed, string $expected): void
    {
        $this->assertSame($expected, DominicanPhone::normalize($typed));
        $this->assertTrue(DominicanPhone::isValid($typed));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalid(): array
    {
        return [
            'empty' => [''],
            'letters' => ['abc'],
            'too short' => ['809555010'],
            'too long' => ['80955501012'],
            'area code of another place without plus' => ['3055550100'],
            'dominican area code too long with plus' => ['+1809555010122'],
            'dominican area code too short with plus' => ['+180955501'],
            'foreign number without plus' => ['612345678'],
            'plus and too few digits' => ['+1234'],
            'plus and too many digits' => ['+1234567890123456'],
            'plus and a zero country code' => ['+0612345678'],
        ];
    }

    #[DataProvider('invalid')]
    public function test_it_refuses_the_rest(string $typed): void
    {
        $this->assertNull(DominicanPhone::normalize($typed));
        $this->assertFalse(DominicanPhone::isValid($typed));
    }
}
