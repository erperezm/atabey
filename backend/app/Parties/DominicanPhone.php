<?php

namespace App\Parties;

/**
 * Phone numbers as the project stores them (ATB-4.2): always `+` and the country code, digits
 * only (E.164). Dominican numbers (area codes 809, 829 and 849) may be typed the way people
 * write them — "809-555-0101", "(829) 555 0101", "1 849 555 0101" — and become "+18095550101".
 * A number from another country is accepted only when typed with its `+` and country code.
 */
final class DominicanPhone
{
    /** Area codes of the Dominican Republic, all inside the North American plan (+1). */
    private const AREA_CODES = ['809', '829', '849'];

    /** The longest and shortest an international number can be (E.164, without the `+`). */
    private const MIN_INTERNATIONAL = 8;

    private const MAX_INTERNATIONAL = 15;

    /** The number in E.164 form, or null when it is not a valid phone number. */
    public static function normalize(string $number): ?string
    {
        $number = trim($number);
        $international = str_starts_with($number, '+');
        $digits = preg_replace('/\D/', '', $number) ?? '';

        if (! $international) {
            // "1" is the country code of the plan; people often type it before the area code.
            if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
                $digits = substr($digits, 1);
            }

            return strlen($digits) === 10 && in_array(substr($digits, 0, 3), self::AREA_CODES, true)
                ? '+1'.$digits
                : null;
        }

        // A "+1" number with a Dominican area code must have exactly ten digits after the 1.
        if (str_starts_with($digits, '1') && in_array(substr($digits, 1, 3), self::AREA_CODES, true)) {
            return strlen($digits) === 11 ? '+'.$digits : null;
        }

        $length = strlen($digits);

        return $length >= self::MIN_INTERNATIONAL && $length <= self::MAX_INTERNATIONAL && $digits[0] !== '0'
            ? '+'.$digits
            : null;
    }

    public static function isValid(string $number): bool
    {
        return self::normalize($number) !== null;
    }
}
