<?php

namespace App\Catalog;

/**
 * Tells whether text is a barcode value Atabey accepts (ATB-3.7).
 *
 * Barcodes are typed or scanned by a reader that sends them as text, so only the value is
 * checked, never an image. Numeric codes of 8, 12 or 13 digits are EAN-8, UPC-A and EAN-13: their
 * last digit is a check digit and must be right, which catches most mistyped or half-read
 * codes. Anything else is taken as Code 128 text: printable ASCII without spaces.
 */
final class BarcodeFormat
{
    /** The longest value kept. */
    public const MAX_LENGTH = 48;

    public static function isValid(string $code): bool
    {
        if ($code === '' || strlen($code) > self::MAX_LENGTH) {
            return false;
        }

        if (ctype_digit($code) && in_array(strlen($code), [8, 12, 13], true)) {
            return self::checkDigit(substr($code, 0, -1)) === (int) substr($code, -1);
        }

        // Code 128 text: visible ASCII only (space excluded), so a scanner's stray line break
        // or an accented letter is refused.
        return preg_match('/^[\x21-\x7E]+$/D', $code) === 1;
    }

    /**
     * The GTIN check digit of the digits before it. Weights alternate 3 and 1 starting from the
     * digit next to the check digit, which is the same rule for EAN-8, UPC-A and EAN-13.
     */
    private static function checkDigit(string $body): int
    {
        $sum = 0;
        $weight = 3;

        for ($i = strlen($body) - 1; $i >= 0; $i--) {
            $sum += (int) $body[$i] * $weight;
            $weight = $weight === 3 ? 1 : 3;
        }

        return (10 - $sum % 10) % 10;
    }
}
