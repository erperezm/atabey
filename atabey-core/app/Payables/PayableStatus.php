<?php

namespace App\Payables;

/** Where a payable is: owing, settled by payments, or cancelled with the document that created it. */
enum PayableStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    /** The purchase or expense it came from was voided (it had no payments). */
    case Voided = 'voided';
}
