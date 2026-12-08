<?php

namespace Tests\Unit\Catalog;

use App\Catalog\BarcodeFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Which texts count as a barcode (ATB-3.7). */
class BarcodeFormatTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function valid(): array
    {
        return [
            'EAN-13' => ['4006381333931'],
            'EAN-13 Dominican prefix' => ['7461234567890'],
            'UPC-A' => ['036000291452'],
            'EAN-8' => ['96385074'],
            'Code 128 letters and digits' => ['ABC-123/x'],
            'Code 128 numeric of another length' => ['12345'],
            'a long Code 128' => ['A12345678901234567890123456789012345678901234567'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalid(): array
    {
        return [
            'empty' => [''],
            'EAN-13 with a wrong check digit' => ['4006381333930'],
            'UPC-A with a wrong check digit' => ['036000291453'],
            'EAN-8 with a wrong check digit' => ['96385073'],
            'a space inside' => ['AB 12'],
            'a line break from the scanner' => ["ABC123\n"],
            'an accented letter' => ['Café12'],
            'too long' => [str_repeat('A', 49)],
        ];
    }

    #[DataProvider('valid')]
    public function test_accepts_common_barcodes(string $code): void
    {
        $this->assertTrue(BarcodeFormat::isValid($code), $code);
    }

    #[DataProvider('invalid')]
    public function test_refuses_wrong_or_unreadable_values(string $code): void
    {
        $this->assertFalse(BarcodeFormat::isValid($code), $code);
    }
}
