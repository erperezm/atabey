<?php

namespace App\Audit;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Put this trait on a model so that every create, change and delete is written to the audit log
 * without anyone having to remember (ATB-9.3). It records the changed fields before and after.
 *
 * Eloquent only fires the events this relies on when the model itself is saved or deleted, so
 * never change audited records with a mass `Model::query()->update()` or `->delete()`: those
 * skip the audit log. Load the record and call `save()` or `delete()`.
 *
 * A model hides fields from the log by listing them in `auditExcept()`; passwords and tokens are
 * always left out.
 */
trait Audited
{
    use LogsActivity;

    /** Fields that never go to the audit log. */
    private const ALWAYS_EXCEPT = ['password', 'remember_token', 'created_at', 'updated_at'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logExcept([...self::ALWAYS_EXCEPT, ...$this->auditExcept()])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName($this->auditLogName());
    }

    /**
     * Extra fields to leave out of the log.
     *
     * @return list<string>
     */
    protected function auditExcept(): array
    {
        return [];
    }

    /** The name of the log: the table by default. */
    protected function auditLogName(): string
    {
        return $this->getTable();
    }
}
