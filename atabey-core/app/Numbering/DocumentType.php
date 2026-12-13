<?php

namespace App\Numbering;

/**
 * The kinds of document that get a sequential number, counted separately in every project.
 *
 * Add a case here when a new kind of document needs its own sequence; no migration is needed.
 */
enum DocumentType: string
{
    case Purchase = 'purchase';
    case Invoice = 'invoice';
    case Payment = 'payment';
    case Expense = 'expense';
    case SupplierPayment = 'supplier_payment';
    case SaleReturn = 'sale_return';

    /** Short prefix shown before the number in screens and printed documents. */
    public function prefix(): string
    {
        return match ($this) {
            self::Purchase => 'PUR',
            self::Invoice => 'INV',
            self::Payment => 'PAY',
            self::Expense => 'EXP',
            self::SupplierPayment => 'SPY',
            self::SaleReturn => 'RET',
        };
    }

    /** The human-readable reference for a number, for example `INV-000042`. */
    public function reference(int $number): string
    {
        return sprintf('%s-%06d', $this->prefix(), $number);
    }
}
