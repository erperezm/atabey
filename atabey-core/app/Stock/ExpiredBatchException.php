<?php

namespace App\Stock;

use RuntimeException;

/** Raised when goods of a batch past its expiry date would be sold or consumed (ATB-7.5). */
class ExpiredBatchException extends RuntimeException
{
    public function __construct(public readonly string $expiryDate)
    {
        parent::__construct(__('stock.expired_batch', ['date' => $expiryDate]));
    }
}
