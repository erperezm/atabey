<?php

namespace Tests\Feature\Admin;

use App\Models\Project;
use App\Models\User;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Deactivating users and removing them from a project (ATB-2.5). */
class UserDeactivationTest extends TestCase
{
    use RefreshesDatabase;

    public function test_the_platform_admin_deactivates_and_reactivates_a_user(): void
    {
        $platform = User::factory()->platformAdmin()->create();
        $user = User::factory()->create(['name' => 'Ana']);

        $this->actingAs($platform, 'web')->postJson("/api/admin/users/{$user->id}/deactivate")
            ->assertOk()->assertJsonPath('is_active', false)->assertJsonPath('name', 'Ana');
        $this->assertFalse($user->fresh()->is_active);

        $this->postJson("/api/admin/users/{$user->id}/activate")->assertOk()->assertJsonPath('is_active', true);
    }

    public function test_the_user_list_shows_status_and_project_count(): void
    {
        $platform = User::factory()->platformAdmin()->create();
        $user = User::factory()->create();
        app(Members::class)->add(Project::factory()->create(), $user, ProjectRole::Viewer);

        $rows = $this->actingAs($platform, 'web')->getJson('/api/admin/users')->assertOk()->json();

        $counts = array_column($rows, 'projects_count');
        sort($counts);
        $this->assertSame([0, 1], $counts);
        $this->assertTrue($rows[0]['is_active']);
    }

    public function test_only_the_platform_admin_manages_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->getJson('/api/admin/users')->assertForbidden();
        $this->postJson("/api/admin/users/{$user->id}/deactivate")->assertForbidden();
    }

    public function test_nobody_deactivates_themselves(): void
    {
        $platform = User::factory()->platformAdmin()->create();

        $this->actingAs($platform, 'web')->postJson("/api/admin/users/{$platform->id}/deactivate")
            ->assertUnprocessable()->assertJsonValidationErrors('user');
    }

    public function test_the_last_active_platform_admin_cannot_be_deactivated(): void
    {
        $first = User::factory()->platformAdmin()->create();
        $second = User::factory()->platformAdmin()->create(['is_active' => false]);

        $this->actingAs($first, 'web')->postJson("/api/admin/users/{$second->id}/deactivate")->assertOk();
        $other = User::factory()->platformAdmin()->create();
        $this->actingAs($other, 'web')->postJson("/api/admin/users/{$first->id}/deactivate")->assertOk();
        $this->assertTrue($other->fresh()->is_active);
    }

    public function test_a_session_open_at_deactivation_stops_working(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web')->getJson('/api/user')->assertOk();

        $user->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();

        $this->actingAs($user->fresh(), 'web')->getJson('/api/user')
            ->assertUnauthorized()->assertJsonPath('message', 'This account has been deactivated. Ask an administrator.');
    }

    public function test_a_deactivated_user_cannot_sign_in(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
    }

    public function test_a_deactivated_user_keeps_their_name_in_the_member_list(): void
    {
        $platform = User::factory()->platformAdmin()->create();
        $project = Project::factory()->create();
        $user = User::factory()->create(['name' => 'Ana']);
        app(Members::class)->add($project, $user, ProjectRole::Operator);

        $this->actingAs($platform, 'web')->postJson("/api/admin/users/{$user->id}/deactivate")->assertOk();

        $this->getJson("/api/projects/{$project->id}/members")
            ->assertJsonFragment(['name' => 'Ana', 'is_active' => false]);
    }

    public function test_an_admin_removes_a_member_from_the_project_only(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $admin = User::factory()->create();
        $user = User::factory()->create(['last_project_id' => $a->id]);
        app(Members::class)->add($a, $admin, ProjectRole::Admin);
        app(Members::class)->add($a, $user, ProjectRole::Operator);
        app(Members::class)->add($b, $user, ProjectRole::Operator);

        $this->actingAs($admin, 'web')->deleteJson("/api/projects/{$a->id}/members/{$user->id}")->assertNoContent();

        $this->assertNull($a->roleOf($user));
        $this->assertSame(ProjectRole::Operator, $b->roleOf($user));
        $this->assertNull($user->fresh()->last_project_id);
        $this->assertNotNull(User::query()->find($user->id), 'the user and their history stay');
    }

    public function test_a_removed_member_loses_access_at_once(): void
    {
        $project = Project::factory()->create();
        $admin = User::factory()->create();
        $user = User::factory()->create();
        app(Members::class)->add($project, $admin, ProjectRole::Admin);
        app(Members::class)->add($project, $user, ProjectRole::Viewer);
        $this->actingAs($user, 'web')->getJson("/api/projects/{$project->id}")->assertOk();

        app(Members::class)->remove($project, $user);
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->actingAs($user->fresh(), 'web')->getJson("/api/projects/{$project->id}")->assertForbidden();
    }

    public function test_the_last_admin_cannot_be_removed(): void
    {
        $project = Project::factory()->create();
        $admin = User::factory()->create();
        app(Members::class)->add($project, $admin, ProjectRole::Admin);

        $this->actingAs($admin, 'web')->deleteJson("/api/projects/{$project->id}/members/{$admin->id}")
            ->assertUnprocessable()->assertJsonValidationErrors('user');
    }

    public function test_only_a_manager_removes_members_and_only_real_members(): void
    {
        $project = Project::factory()->create();
        $operator = User::factory()->create();
        $outsider = User::factory()->create();
        $admin = User::factory()->create();
        app(Members::class)->add($project, $operator, ProjectRole::Operator);
        app(Members::class)->add($project, $admin, ProjectRole::Admin);

        $this->actingAs($operator, 'web')->deleteJson("/api/projects/{$project->id}/members/{$admin->id}")->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($admin, 'web')->deleteJson("/api/projects/{$project->id}/members/{$outsider->id}")->assertNotFound();
    }
}
