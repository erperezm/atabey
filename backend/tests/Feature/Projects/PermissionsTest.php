<?php

namespace Tests\Feature\Projects;

use App\Backup\ProjectDump;
use App\Models\Project;
use App\Models\User;
use App\Projects\Members;
use App\Projects\Permissions;
use App\Projects\PermissionSync;
use App\Projects\ProjectRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/**
 * ATB-2.4: each role limited to its own actions, enforced on the server. The matrix test goes
 * through real HTTP requests, so it covers middleware, project team and Gate together.
 */
class PermissionsTest extends TestCase
{
    use RefreshesDatabase;

    /** What each role must be able to do, written out by hand so the catalog is not graded by itself. */
    private const EXPECTED = [
        'viewer' => ['stats.sales.view', 'stats.purchases.view', 'stats.inventory.view', 'stock.view'],
        'operator' => ['stats.sales.view', 'stats.purchases.view', 'stats.inventory.view', 'cost.view', 'discount.give', 'stock.view', 'stock.transfer', 'stock.shrink'],
        'admin' => [
            'stats.sales.view', 'stats.purchases.view', 'stats.inventory.view', 'cost.view', 'discount.give',
            'stats.finance.view', 'members.manage', 'settings.manage', 'exchange_rate.set', 'audit.view', 'reports.view', 'stock.view', 'stock.transfer', 'stock.shrink', 'stock.delete', 'stock.count', 'warehouses.manage', 'locations.manage', 'accounts.view', 'accounts.manage', 'recurring_expenses.manage', 'printers.manage',
        ],
    ];

    /** Standard actions per role for every module. */
    private const MODULE_EXPECTED = [
        'viewer' => ['view'],
        'operator' => ['view', 'create', 'update', 'void'],
        'admin' => ['view', 'create', 'update', 'void', 'delete', 'correct'],
    ];

    private function member(Project $project, ProjectRole $role): User
    {
        $user = User::factory()->create();
        app(Members::class)->add($project, $user, $role);

        return $user;
    }

    /** @return array<string, int> role => status for a probe route guarded by the permission */
    private function statusesFor(Project $project, string $permission): array
    {
        $slug = str_replace('.', '-', $permission);
        Route::middleware(['auth:sanctum', 'project.member', 'can:'.$permission])
            ->get("api/projects/{project}/probe/{$slug}", fn () => response()->noContent());

        $statuses = [];
        foreach (ProjectRole::cases() as $role) {
            $this->app['auth']->forgetGuards();
            $this->flushSession();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $user = $this->member($project, $role);
            $statuses[$role->value] = $this->actingAs($user, 'web')
                ->getJson("/api/projects/{$project->id}/probe/{$slug}")->getStatusCode();
        }

        return $statuses;
    }

    public function test_the_catalog_is_cumulative_and_denies_unknown_permissions(): void
    {
        foreach (Permissions::all() as $permission => $lowest) {
            $this->assertTrue(Permissions::allows(ProjectRole::Admin, $permission), $permission);
        }
        $this->assertFalse(Permissions::allows(ProjectRole::Admin, 'nothing.at.all'));
        $this->assertSame([], array_diff(Permissions::for(ProjectRole::Viewer), Permissions::for(ProjectRole::Operator)));
        $this->assertSame([], array_diff(Permissions::for(ProjectRole::Operator), Permissions::for(ProjectRole::Admin)));
    }

    public function test_every_fine_grained_permission_by_role_over_http(): void
    {
        $project = Project::factory()->create();

        foreach (Permissions::FINE as $permission => $_) {
            $statuses = $this->statusesFor($project, $permission);

            foreach (ProjectRole::cases() as $role) {
                $expected = in_array($permission, self::EXPECTED[$role->value], true) ? 204 : 403;
                $this->assertSame($expected, $statuses[$role->value], "{$role->value} on {$permission}");
            }
        }
    }

    public function test_every_action_of_every_module_by_role_over_http(): void
    {
        config(['atabey.modules' => ['products', 'purchases']]);
        $project = Project::factory()->create();
        app(PermissionSync::class)->project($project);

        foreach (['products', 'purchases'] as $module) {
            foreach (array_keys(Permissions::ACTIONS) as $action) {
                $statuses = $this->statusesFor($project, "{$module}.{$action}");

                foreach (ProjectRole::cases() as $role) {
                    $expected = in_array($action, self::MODULE_EXPECTED[$role->value], true) ? 204 : 403;
                    $this->assertSame($expected, $statuses[$role->value], "{$role->value} on {$module}.{$action}");
                }
            }
        }
    }

    public function test_an_unknown_permission_is_denied_to_everyone_even_admins(): void
    {
        $project = Project::factory()->create();

        $this->assertSame(['viewer' => 403, 'operator' => 403, 'admin' => 403], $this->statusesFor($project, 'secret.thing'));
    }

    public function test_the_same_user_has_different_permissions_in_each_project(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $user = User::factory()->create();
        app(Members::class)->add($a, $user, ProjectRole::Admin);
        app(Members::class)->add($b, $user, ProjectRole::Viewer);
        Route::middleware(['auth:sanctum', 'project.member', 'can:stats.finance.view'])
            ->get('api/projects/{project}/finance', fn () => response()->noContent());
        $this->actingAs($user, 'web');

        $this->getJson("/api/projects/{$a->id}/finance")->assertNoContent();
        $this->getJson("/api/projects/{$b->id}/finance")->assertForbidden();
    }

    public function test_a_non_member_has_no_permissions_at_all(): void
    {
        $project = Project::factory()->create();
        Route::middleware(['auth:sanctum', 'project.member', 'can:stats.sales.view'])
            ->get('api/projects/{project}/sales', fn () => response()->noContent());

        $this->actingAs(User::factory()->create(), 'web')
            ->getJson("/api/projects/{$project->id}/sales")->assertForbidden();
    }

    public function test_changing_a_role_changes_the_permissions_at_once(): void
    {
        $project = Project::factory()->create();
        $this->member($project, ProjectRole::Admin);
        $user = $this->member($project, ProjectRole::Operator);
        Route::middleware(['auth:sanctum', 'project.member', 'can:cost.view'])
            ->get('api/projects/{project}/costs', fn () => response()->noContent());

        $this->actingAs($user, 'web')->getJson("/api/projects/{$project->id}/costs")->assertNoContent();

        app(Members::class)->changeRole($project, $user, ProjectRole::Viewer);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($user->fresh(), 'web')->getJson("/api/projects/{$project->id}/costs")->assertForbidden();
    }

    public function test_the_project_answer_lists_what_the_user_may_do(): void
    {
        $project = Project::factory()->create();
        $viewer = $this->member($project, ProjectRole::Viewer);

        $permissions = $this->actingAs($viewer, 'web')->getJson("/api/projects/{$project->id}")
            ->assertOk()->json('permissions');

        $this->assertContains('stats.sales.view', $permissions);
        $this->assertNotContains('cost.view', $permissions);
        $this->assertNotContains('members.manage', $permissions);
    }

    public function test_a_new_project_gets_its_three_roles_with_their_permissions(): void
    {
        $project = Project::factory()->create();

        $roles = Role::query()->where('project_id', $project->id)->orderBy('name')->get();

        $this->assertSame(['admin', 'operator', 'viewer'], $roles->pluck('name')->all());
        $this->assertEqualsCanonicalizing(
            Permissions::for(ProjectRole::Operator),
            $roles->firstWhere('name', 'operator')->permissions->pluck('name')->all(),
        );
    }

    public function test_the_sync_rebuilds_roles_from_the_memberships_and_can_be_repeated(): void
    {
        $project = Project::factory()->create();
        $user = $this->member($project, ProjectRole::Operator);
        $other = Project::factory()->create();
        $this->member($other, ProjectRole::Admin);

        DB::table('model_has_roles')->delete(); // simulate a restore that lost the copy
        DB::table('role_has_permissions')->delete();
        app(PermissionSync::class)->all();
        app(PermissionSync::class)->all();

        $this->assertSame(2, DB::table('model_has_roles')->count());
        app(PermissionRegistrar::class)->setPermissionsTeamId($project->id);
        $this->assertTrue($user->fresh()->hasPermissionTo('cost.view'));
        $this->assertFalse($user->fresh()->hasPermissionTo('members.manage'));
    }

    public function test_an_old_migration_can_sync_before_the_grants_table_exists(): void
    {
        $project = Project::factory()->create();
        $user = $this->member($project, ProjectRole::Operator);
        DB::table('model_has_roles')->delete();

        // Upgrading from a release older than the grants table: the sync must not read it.
        $sync = new class extends PermissionSync
        {
            protected function grantsTableExists(): bool
            {
                return false;
            }
        };
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $sync->all();

        $this->assertSame([], array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'permission_grants'))));
        $this->assertSame(1, DB::table('model_has_roles')->count());
        app(PermissionRegistrar::class)->setPermissionsTeamId($project->id);
        $this->assertTrue($user->fresh()->hasPermissionTo('cost.view'));
    }

    public function test_every_membership_has_the_matching_permission_role(): void
    {
        $project = Project::factory()->create();
        foreach (ProjectRole::cases() as $role) {
            $this->member($project, $role);
        }

        $stored = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.project_id', $project->id)
            ->pluck('roles.name', 'model_has_roles.model_id')->all();
        $memberships = DB::table('project_user')->where('project_id', $project->id)->pluck('role', 'user_id')->all();

        $this->assertEquals($memberships, $stored);
    }

    public function test_the_project_backup_leaves_out_the_derived_permission_tables(): void
    {
        $project = Project::factory()->create();
        $sql = '';
        (new ProjectDump)->write($project, function (string $piece) use (&$sql): void {
            $sql .= $piece;
        });

        $this->assertStringNotContainsString('`roles`', $sql);
        $this->assertStringNotContainsString('model_has_roles', $sql);
    }
}
