<?php

namespace App\Accounting;

/** The six kinds of account; the first digit of the code says which (ATB-16.1). */
enum AccountType: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Income = 'income';
    case Cost = 'cost';
    case Expense = 'expense';

    /** The type a code belongs to by its first digit, or null when it starts with 0 or 7 to 9. */
    public static function fromCode(string $code): ?self
    {
        return match ($code[0] ?? '') {
            '1' => self::Asset,
            '2' => self::Liability,
            '3' => self::Equity,
            '4' => self::Income,
            '5' => self::Cost,
            '6' => self::Expense,
            default => null,
        };
    }
}
