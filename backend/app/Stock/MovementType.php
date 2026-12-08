<?php

namespace App\Stock;

/** Why stock changed (ATB-7.2). Each kind is recorded as a movement of the ledger. */
enum MovementType: string
{
    case Receipt = 'receipt';
    case Issue = 'issue';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case Shrinkage = 'shrinkage';
    case Adjustment = 'adjustment';
    /** Puts back what a voided document had taken out (ATB-9.1). */
    case Reversal = 'reversal';
}
