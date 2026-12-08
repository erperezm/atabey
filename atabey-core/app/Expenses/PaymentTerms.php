<?php

namespace App\Expenses;

/** Paid at once, or owed to the supplier (a credit expense creates a payable, ATB-10.1). */
enum PaymentTerms: string
{
    case Cash = 'cash';
    case Credit = 'credit';
}
