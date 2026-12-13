<?php

namespace App\Projects;

use App\Models\PermissionGrant;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Keeps the permission tables (spatie/laravel-permission, teams = project) in line with the
 * catalog and with the memberships (ATB-2.4).
 *
 * Who holds which role in a project is stored once, in `project_user.role`; the permission
 * tables are a derived copy that this class rebuilds. It is idempotent: running it again changes
 * nothing, so the updater can run it after every release.
 */
class PermissionSync
{
    /** Creates the permissions of the catalog, the three roles of the project and links them. */
    public function project(Project $project): void
    {
        $this->inTeam($project, function () use ($project): void {
            foreach (array_keys(Permissions::all()) as $name) {
                Permission::findOrCreate($name, 'web');
            }

            foreach (ProjectRole::cases() as $role) {
                $model = Role::findOrCreate($role->value, 'web');
                $model->syncPermissions(Permissions::for($role));
            }

            foreach ($project->members()->get() as $member) {
                $role = $project->roleOf($member);
                if ($role !== null) {
                    $this->assign($member, $role);
                    $this->applyGrants($project, $member);
                }
            }
        });
    }

    /** Gives one member the role they have in the project, and no other. */
    public function member(Project $project, User $user, ProjectRole $role): void
    {
        $this->inTeam($project, fn () => $this->assign($user, $role));
    }

    /** Puts the permissions an admin gave the member on top of their role into the permission tables. */
    public function grants(Project $project, User $user): void
    {
        $this->inTeam($project, fn () => $this->applyGrants($project, $user));
    }

    /** Takes every role the user had in the project away. */
    public function revoke(Project $project, User $user): void
    {
        $this->inTeam($project, fn () => $user->syncRoles([]));
    }

    /** Rebuilds everything, for every project. */
    public function all(): void
    {
        Project::query()->each(fn (Project $project) => $this->project($project));
    }

    private function applyGrants(Project $project, User $user): void
    {
        // Migrations older than the grants table sync permissions too; with no table there are no grants.
        if (! $this->grantsTableExists()) {
            return;
        }

        $user->syncPermissions(PermissionGrant::query()->withoutGlobalScopes()
            ->where('project_id', $project->id)->where('user_id', $user->id)->pluck('permission')->all());
    }

    /** Whether `permission_grants` exists yet: it is created by a later migration than the first syncs. */
    protected function grantsTableExists(): bool
    {
        return Schema::hasTable('permission_grants');
    }

    private function assign(User $user, ProjectRole $role): void
    {
        // Roles are looked up in the project team that is active here.
        $user->syncRoles([$role->value]);
    }

    /** Runs a callback with the permission team set to the project, then restores the old one. */
    private function inTeam(Project $project, callable $callback): void
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($project->getKey());

        try {
            $callback();
        } finally {
            $registrar->setPermissionsTeamId($previous);
            $registrar->forgetCachedPermissions();
        }
    }
}
