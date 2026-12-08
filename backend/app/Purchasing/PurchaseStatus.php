<?php

namespace App\Purchasing;

/** Where a purchase is in its life: a draft is edited and leaves inventory alone (ATB-5.1). */
enum PurchaseStatus: string
{
    case Draft = 'draft';
    /** Set by confirming (ATB-5.5): the goods are in inventory. */
    case Confirmed = 'confirmed';
    /** Set by the void action (ATB-9.1), never by editing. */
    case Voided = 'voided';
}
