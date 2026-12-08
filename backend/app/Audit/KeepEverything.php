<?php

namespace App\Audit;

use Spatie\Activitylog\Actions\CleanActivityLogAction;

/**
 * Replaces the package's cleaning action: the audit log is never pruned (ATB-9.3), so
 * `activitylog:clean` is harmless even if someone schedules it by mistake.
 */
class KeepEverything extends CleanActivityLogAction
{
    public function execute(int $maxAgeInDays, ?string $logName = null): int
    {
        return 0;
    }
}
