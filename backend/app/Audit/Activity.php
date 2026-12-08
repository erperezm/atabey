<?php

namespace App\Audit;

use App\Models\Project;
use App\Projects\CurrentProject;
use App\Projects\ProjectScope;
use Illuminate\Database\Query\Builder;
use Spatie\Activitylog\Models\Activity as BaseActivity;

/**
 * One entry of the audit log: who did what to which record, when, and the values before and
 * after (ATB-9.3).
 *
 * - It belongs to the project that was current when it was written (empty for platform events).
 * - Reads are limited to the current project, like every project table (ADR 0007).
 * - It is append-only: saving over an entry, deleting one, or running a mass update or delete
 *   throws {@see AuditLogIsAppendOnly}.
 *
 * @property int|null $project_id
 */
class Activity extends BaseActivity
{
    protected static function booted(): void
    {
        static::addGlobalScope(new ProjectScope);

        static::creating(function (self $activity): void {
            // A project's own history belongs to it, even when the platform admin edits it.
            $activity->project_id ??= $activity->subject_type === (new Project)->getMorphClass()
                ? (int) $activity->subject_id
                : app(CurrentProject::class)->id();
        });
        static::updating(fn () => throw AuditLogIsAppendOnly::for('updated'));
        static::deleting(fn () => throw AuditLogIsAppendOnly::for('deleted'));
    }

    /**
     * @param  Builder  $query
     */
    public function newEloquentBuilder($query): AppendOnlyBuilder
    {
        return new AppendOnlyBuilder($query);
    }
}
