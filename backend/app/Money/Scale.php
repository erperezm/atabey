<?php

namespace App\Money;

/**
 * Decimal places of every kind of number stored in the database (ATB-0.10).
 *
 * One definition keeps columns, calculations and display in agreement. The matching column
 * types are created by the Blueprint macros registered in {@see MoneyServiceProvider}.
 */
final class Scale
{
    /** Totals and balances: DECIMAL(15,2). */
    public const TOTAL = 2;

    /** Unit costs and prices: DECIMAL(15,4). */
    public const UNIT = 4;

    /** Quantities: DECIMAL(15,3). */
    public const QUANTITY = 3;

    /** Exchange rates: DECIMAL(15,6). */
    public const RATE = 6;
}
