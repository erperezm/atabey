<?php

namespace App\Printing;

/** Where a print job stands: waiting for its agent, taken by it, or finished one way or the other. */
enum PrintJobStatus: string
{
    case Pending = 'pending';
    case Printing = 'printing';
    case Printed = 'printed';
    case Failed = 'failed';
    case Expired = 'expired';
}
