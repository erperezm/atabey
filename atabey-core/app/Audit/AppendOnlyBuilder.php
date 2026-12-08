<?php

namespace App\Audit;

use Illuminate\Database\Eloquent\Builder;

/**
 * Query builder of the audit log that refuses to change or remove rows, so that not even a
 * mass `->delete()` or `->update()` can tamper with it (ATB-9.3).
 *
 * @extends Builder<Activity>
 */
class AppendOnlyBuilder extends Builder
{
    /** @param  array<string, mixed>  $values */
    public function update(array $values): int
    {
        throw AuditLogIsAppendOnly::for('updated');
    }

    public function delete(): mixed
    {
        throw AuditLogIsAppendOnly::for('deleted');
    }

    public function forceDelete(): mixed
    {
        throw AuditLogIsAppendOnly::for('deleted');
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int, string>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): int
    {
        throw AuditLogIsAppendOnly::for('updated');
    }
}
