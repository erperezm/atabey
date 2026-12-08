<?php

namespace App\Purchasing;

/** What came in: a loose batch of goods, or a whole container with its own expenses (ATB-5.1). */
enum PurchaseKind: string
{
    case Batch = 'batch';
    case Container = 'container';
}
