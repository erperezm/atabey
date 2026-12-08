<?php

namespace App\Audit;

use LogicException;

/** Thrown when code tries to change or delete an entry of the audit log (ATB-9.3). */
class AuditLogIsAppendOnly extends LogicException
{
    public static function for(string $operation): self
    {
        return new self("The audit log is append-only: it cannot be {$operation}.");
    }
}
