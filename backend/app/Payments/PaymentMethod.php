<?php

namespace App\Payments;

/** How money changed hands in a payment, to a supplier (ATB-10.2) or from a customer (ATB-11.2). */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Transfer = 'transfer';
    case Check = 'check';
    case Card = 'card';
}
