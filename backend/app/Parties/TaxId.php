<?php

namespace App\Parties;

/**
 * Dominican tax identifiers (ATB-4.1): the cédula of a person (11 digits) and the RNC of a
 * company (9 digits). Both end in a check digit, so most typing mistakes are caught before
 * anything is saved.
 *
 * - Cédula: digits are weighted 1, 2, 1, 2… from the left; any product of 10 or more has its
 *   two digits added; the check digit completes the sum to a multiple of 10.
 * - RNC: the first eight digits are weighted 7, 9, 8, 6, 5, 4, 3, 2 and added; the check digit
 *   comes from the remainder of dividing by 11 (0 gives 2, 1 gives 1, otherwise 11 minus it).
 */
final class TaxId
{
    public const CEDULA = 'cedula';

    public const RNC = 'rnc';

    /** The length of each kind of identifier. */
    private const LENGTHS = [self::CEDULA => 11, self::RNC => 9];

    /** @var list<int> */
    private const RNC_WEIGHTS = [7, 9, 8, 6, 5, 4, 3, 2];

    /**
     * The kinds a supplier or customer may have.
     *
     * @return list<string>
     */
    public static function types(): array
    {
        return array_keys(self::LENGTHS);
    }

    /** Only the digits: "001-0000000-9" and "00100000009" are the same number. */
    public static function normalize(string $number): string
    {
        return (string) preg_replace('/\D/', '', $number);
    }

    /** Whether `$number` is a well-formed identifier of the given kind, check digit included. */
    public static function isValid(string $type, string $number): bool
    {
        $digits = self::normalize($number);

        if (! isset(self::LENGTHS[$type]) || strlen($digits) !== self::LENGTHS[$type]) {
            return false;
        }

        return self::checkDigit($type, substr($digits, 0, -1)) === (int) substr($digits, -1);
    }

    /** The check digit that completes `$body` (every digit but the last). */
    public static function checkDigit(string $type, string $body): int
    {
        return $type === self::CEDULA ? self::cedulaCheckDigit($body) : self::rncCheckDigit($body);
    }

    private static function cedulaCheckDigit(string $body): int
    {
        $sum = 0;

        foreach (str_split($body) as $index => $digit) {
            $product = (int) $digit * ($index % 2 === 0 ? 1 : 2);
            $sum += $product > 9 ? $product - 9 : $product;
        }

        return (10 - $sum % 10) % 10;
    }

    private static function rncCheckDigit(string $body): int
    {
        $sum = 0;

        foreach (str_split($body) as $index => $digit) {
            $sum += (int) $digit * (self::RNC_WEIGHTS[$index] ?? 0);
        }

        return match ($sum % 11) {
            0 => 2,
            1 => 1,
            default => 11 - $sum % 11,
        };
    }
}
