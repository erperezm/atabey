<?php

namespace App\Projects;

use App\Models\PermissionGrant;
use App\Models\Project;
use App\Models\User;

/**
 * Who may see which statistics category of a project (ATB-14.1). The role gives a default for each
 * category (ATB-2.4); an admin can give a member more categories on top of it, for instance the
 * finance numbers to an operator. A grant never takes anything away from the role.
 */
class StatsAccess
{
    /** The statistics categories that can be given one by one. */
    public const CATEGORIES = [
        'stats.sales.view',
        'stats.purchases.view',
        'stats.inventory.view',
        'stats.finance.view',
    ];

    public function __construct(private readonly PermissionSync $permissions) {}

    /**
     * Every member with what the role already gives and what was granted on top.
     *
     * @return list<array{user_id: int, name: string, role: string, from_role: list<string>, granted: list<string>}>
     */
    public function list(Project $project): array
    {
        $granted = PermissionGrant::query()->get()->groupBy('user_id');
        $rows = [];
        foreach ($project->members()->orderBy('name')->get() as $member) {
            $role = $project->roleOf($member);
            if ($role === null) {
                continue;
            }
            $rows[] = [
                'user_id' => $member->id,
                'name' => $member->name,
                'role' => $role->value,
                'from_role' => array_values(array_filter(self::CATEGORIES, fn (string $c): bool => Permissions::allows($role, $c))),
                'granted' => $granted->get($member->id)?->pluck('permission')->sort()->values()->all() ?? [],
            ];
        }

        return $rows;
    }

    /**
     * Sets the categories given to a member on top of their role; what the role already gives is
     * ignored. Every added or removed grant is in the audit log.
     *
     * @param  list<string>  $categories
     * @return list<string> What is granted afterwards
     */
    public function set(Project $project, User $member, array $categories, ?int $adminId): array
    {
        $role = $project->roleOf($member);
        $wanted = array_values(array_unique(array_filter(
            $categories,
            fn (string $c): bool => in_array($c, self::CATEGORIES, true) && ($role === null || ! Permissions::allows($role, $c)),
        )));

        $current = PermissionGrant::query()->where('user_id', $member->id)->get();
        foreach ($current as $grant) {
            if (! in_array($grant->permission, $wanted, true)) {
                $grant->delete();
            }
        }
        $have = $current->pluck('permission')->all();
        foreach ($wanted as $permission) {
            if (! in_array($permission, $have, true)) {
                $grant = new PermissionGrant(['user_id' => $member->id, 'permission' => $permission]);
                $grant->granted_by = $adminId;
                $grant->save();
            }
        }

        $this->permissions->grants($project, $member);
        sort($wanted);

        return $wanted;
    }

    /**
     * What the member has on top of their role in this project.
     *
     * @return list<string>
     */
    public function grantedTo(Project $project, User $member): array
    {
        return PermissionGrant::query()->withoutGlobalScopes()->where('project_id', $project->id)
            ->where('user_id', $member->id)->pluck('permission')->values()->all();
    }
}
