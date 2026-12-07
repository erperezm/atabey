<?php

namespace App\Projects;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restricts every query of a project-scoped model to the current project (ADR 0007).
 *
 * With no current project the query matches nothing (fail closed).
 *
 * @implements Scope<Model>
 */
class ProjectScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $projectId = app(CurrentProject::class)->id();

        $column = $model->qualifyColumn('project_id');

        if ($projectId === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($column, $projectId);
    }
}
