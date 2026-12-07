<?php

namespace App\Projects;

use App\Models\Project;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Put this trait on every model whose table has a project_id column (ADR 0007).
 *
 * - Reads are filtered by {@see ProjectScope}.
 * - On create, project_id is taken from the current project; a different one is refused.
 * - project_id can never change afterwards.
 *
 * To read across projects on purpose (platform tasks), use `withoutGlobalScope(ProjectScope::class)`.
 */
trait BelongsToProject
{
    public static function bootBelongsToProject(): void
    {
        static::addGlobalScope(new ProjectScope);

        static::creating(function ($model): void {
            $current = app(CurrentProject::class)->id();

            if ($current === null) {
                throw new MissingProjectException('Cannot create '.$model::class.' without a current project.');
            }

            if ($model->project_id !== null && (int) $model->project_id !== $current) {
                throw new MissingProjectException('Cannot create '.$model::class.' in another project.');
            }

            $model->project_id = $current;
        });

        static::updating(function ($model): void {
            if ($model->isDirty('project_id')) {
                throw new MissingProjectException('The project of '.$model::class.' cannot be changed.');
            }
        });
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
