<?php

namespace Tests\Concerns;

use App\Models\Project;
use App\Models\User;
use App\Projects\ProjectRole;

/**
 * Helpers to set up projects, users and memberships in tests.
 */
trait BuildsProjects
{
    protected function makeProject(string $name = 'Project'): Project
    {
        return Project::query()->create(['name' => $name]);
    }

    protected function makeMember(Project $project, ProjectRole $role = ProjectRole::Operator): User
    {
        $user = User::factory()->create();
        $project->members()->attach($user, ['role' => $role->value]);

        return $user;
    }
}
