<?php

namespace App\Projects;

use App\Models\Project;
use Closure;

/**
 * The project the code is working for right now.
 *
 * The membership middleware sets it for every request under /api/projects/{project}. The
 * global scope reads it to filter queries and the models read it to stamp project_id. Jobs,
 * seeders and tests that run outside a request use {@see self::runAs()}.
 *
 * When nothing is set, project-scoped queries return nothing and creating a record fails:
 * forgetting to set a project can never leak another project's data.
 */
class CurrentProject
{
    private ?Project $project = null;

    public function set(?Project $project): void
    {
        $this->project = $project;
    }

    public function get(): ?Project
    {
        return $this->project;
    }

    public function id(): ?int
    {
        return $this->project?->getKey();
    }

    public function has(): bool
    {
        return $this->project !== null;
    }

    /**
     * Runs the callback as if inside the given project, then restores the previous one.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(Project $project, Closure $callback): mixed
    {
        $previous = $this->project;
        $this->project = $project;

        try {
            return $callback();
        } finally {
            $this->project = $previous;
        }
    }
}
