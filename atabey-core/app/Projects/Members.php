<?php

namespace App\Projects;

use App\Models\PermissionGrant;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who belongs to a project and with which role (ATB-2.2). One role per user and project; the
 * same user can be admin in one project, operator in another and absent from a third.
 */
class Members
{
    public function __construct(private readonly PermissionSync $permissions) {}

    /**
     * The members of a project, by name.
     *
     * @return list<array{user_id: int, name: string, email: string, role: string, is_active: bool}>
     */
    public function list(Project $project): array
    {
        return DB::table('project_user')
            ->join('users', 'users.id', '=', 'project_user.user_id')
            ->where('project_user.project_id', $project->id)
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.email', 'users.is_active', 'project_user.role'])
            ->map(fn (object $row): array => [
                'user_id' => (int) $row->id,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
                'role' => (string) $row->role,
                'is_active' => (bool) $row->is_active,
            ])
            ->all();
    }

    /**
     * One member in the shape of {@see list()}, or null when the user is not a member.
     *
     * @return array{user_id: int, name: string, email: string, role: string, is_active: bool}|null
     */
    public function find(Project $project, User $user): ?array
    {
        foreach ($this->list($project) as $member) {
            if ($member['user_id'] === $user->id) {
                return $member;
            }
        }

        return null;
    }

    /** Gives the user a role in the project. They must not be a member yet. */
    public function add(Project $project, User $user, ProjectRole $role): void
    {
        if ($project->members()->whereKey($user->getKey())->exists()) {
            throw ValidationException::withMessages(['email' => [__('members.already')]]);
        }

        $project->members()->attach($user, ['role' => $role->value]);
        $this->permissions->member($project, $user, $role);
        $this->audit($project, $user, 'member_added', ['role' => $role->value]);
    }

    /**
     * Changes a member's role. A project always keeps at least one admin, so the last one
     * cannot be demoted.
     */
    public function changeRole(Project $project, User $user, ProjectRole $role): void
    {
        if ($role !== ProjectRole::Admin
            && $project->roleOf($user) === ProjectRole::Admin
            && $this->adminCount($project) <= 1) {
            throw ValidationException::withMessages(['role' => [__('members.last_admin')]]);
        }

        $oldRole = $project->roleOf($user)?->value;

        $project->members()->updateExistingPivot($user->getKey(), ['role' => $role->value]);
        $this->permissions->member($project, $user, $role);
        $this->audit($project, $user, 'member_role_changed', ['role' => $role->value, 'old_role' => $oldRole]);
    }

    /**
     * Takes the user out of the project (ATB-2.5). The user and everything they did stay, so
     * documents and audit entries keep their name; they just cannot enter this project any more.
     * A project always keeps at least one admin.
     */
    public function remove(Project $project, User $user): void
    {
        if ($project->roleOf($user) === ProjectRole::Admin && $this->adminCount($project) <= 1) {
            throw ValidationException::withMessages(['user' => [__('members.last_admin_remove')]]);
        }

        $oldRole = $project->roleOf($user)?->value;

        $project->members()->detach($user->getKey());
        // What an admin had given them on top of the role goes with the membership.
        PermissionGrant::query()->withoutGlobalScopes()->where('project_id', $project->id)
            ->where('user_id', $user->id)->get()->each->delete();
        $this->permissions->revoke($project, $user);
        $this->audit($project, $user, 'member_removed', ['old_role' => $oldRole]);

        // Do not reopen, on the next sign-in, a project they can no longer enter.
        if ($user->last_project_id === $project->getKey()) {
            $user->forceFill(['last_project_id' => null])->save();
        }
    }

    /**
     * Writes who was given, changed or lost a role to the audit log (ATB-9.3). Membership lives in
     * a pivot table, which the automatic logging does not see, so it is recorded here.
     *
     * @param  array<string, string|null>  $details
     */
    private function audit(Project $project, User $user, string $event, array $details): void
    {
        activity('members')
            ->performedOn($project)
            ->event($event)
            ->withProperties(['user_id' => $user->getKey(), 'user' => $user->name, ...$details])
            ->log(str_replace('_', ' ', $event));
    }

    private function adminCount(Project $project): int
    {
        return $project->members()->wherePivot('role', ProjectRole::Admin->value)->count();
    }
}
