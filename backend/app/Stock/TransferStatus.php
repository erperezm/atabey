<?php

namespace App\Stock;

/** Where a transfer of stock stands (ATB-7.3, ATB-7.8). */
enum TransferStatus: string
{
    /** Moved inside one warehouse; nothing waits for anyone. */
    case Completed = 'completed';
    /** Left its warehouse and has not been received at the other one yet. */
    case InTransit = 'in_transit';
    /** Received at the destination warehouse. */
    case Received = 'received';
    /** Called back while in transit and returned to its origin. */
    case Cancelled = 'cancelled';
    /** Voided afterwards with a reason: the goods went back to where they came from (ATB-9.1). */
    case Voided = 'voided';
}
