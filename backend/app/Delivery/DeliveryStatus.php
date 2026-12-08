<?php

namespace App\Delivery;

/** Where a delivery stands: waiting in the queue, sent, or given up after its attempts (ATB-13.8). */
enum DeliveryStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
}
