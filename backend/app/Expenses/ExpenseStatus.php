<?php

namespace App\Expenses;

/** Where an expense is in its life: a draft is edited, a confirmed one counts, a voided one does not. */
enum ExpenseStatus: string
{
    case Draft = 'draft';
    case Confirmed = 'confirmed';
    /** Set by the void action (ATB-9.1), never by editing. */
    case Voided = 'voided';
}
