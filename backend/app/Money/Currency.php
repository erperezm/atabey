<?php

namespace App\Money;

/**
 * Currencies Atabey works with. The code is what gets stored (a 3-letter column).
 */
enum Currency: string
{
    /** Dominican peso: the currency of the books and of every tax document. */
    case DOP = 'DOP';

    case USD = 'USD';

    /** Symbol for display. */
    public function symbol(): string
    {
        return match ($this) {
            self::DOP => 'RD$',
            self::USD => 'US$',
        };
    }
}
