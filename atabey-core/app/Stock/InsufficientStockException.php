<?php

namespace App\Stock;

use RuntimeException;

/** Raised when a movement would leave a location with less than nothing (ATB-7.2). */
class InsufficientStockException extends RuntimeException
{
    public function __construct(public readonly string $available, public readonly string $requested)
    {
        parent::__construct(__('stock.insufficient', ['available' => $available, 'requested' => $requested]));
    }
}
