<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\User;
use App\Projects\ProjectRole;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

class ProjectMembersTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['name' => 'Cibao']);
    }

    private function member(ProjectRole $role, ?Project $project = null): User
    {
        $user = User::factory()->create();
        ($project ?? $this->project)->members()->attach($user, ['role' => $role->value]);

        return $user;
    }

    private function url(?Project $project = null, string $suffix = ''): string
    {
        return '/api/projects/'.($project ?? $this->project)->id.'/members'.$suffix;
    }

    public function test_a_project_admin_lists_the_members(): void
    {
        $admin = $this->member(ProjectRole::Admin);
        $this->member(ProjectRole::Viewer);

        $this->actingAs($admin, 'web')->getJson($this->url())
            ->assertOk()->assertJsonCount(2)->assertJsonStructure([['user_id', 'name', 'email', 'role', 'is_active']]);
    }

    public function test_the_platform_admin_manages_members_without_being_one(): void
    {
        $platform = User::factory()->platformAdmin()->create();

        $this->actingAs($platform, 'web')
            ->postJson($this->url(), ['email' => 'ana@example.com', 'name' => 'Ana', 'role' => 'admin', 'password' => 'first-pass-1'])
            ->assertCreated()->assertJsonPath('role', 'admin');

        $this->getJson($this->url())->assertOk()->assertJsonCount(1);
    }

    public function test_a_new_user_is_created_with_a_first_password_and_a_role(): void
    {
        $admin = $this->member(ProjectRole::Admin);

        $this->actingAs($admin, 'web')
            ->postJson($this->url(), ['email' => 'bea@example.com', 'name' => 'Bea', 'role' => 'operator', 'password' => 'first-pass-1'])
            ->assertCreated()
            ->assertJsonPath('email', 'bea@example.com')
            ->assertJsonPath('role', 'operator')
            ->assertJsonPath('is_active', true);

        $user = User::query()->where('email', 'bea@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('first-pass-1', $user->password));
        $this->assertFalse($user->is_platform_admin);
    }

    public function test_a_new_user_needs_a_name_and_a_password(): void
    {
        $admin = $this->member(ProjectRole::Admin);

        $this->actingAs($admin, 'web')
            ->postJson($this->url(), ['email' => 'new@example.com', 'role' => 'viewer'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'password']);
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_an_existing_user_is_added_with_just_their_email_and_a_role(): void
    {
        $admin = $this->member(ProjectRole::Admin);
        $other = Project::factory()->create();
        $user = $this->member(ProjectRole::Admin, $other);

        $this->actingAs($admin, 'web')
            ->postJson($this->url(), ['email' => $user->email, 'role' => 'viewer'])
            ->assertCreated()->assertJsonPath('user_id', $user->id);

        // Admin in one project, viewer in another.
        $this->assertSame(ProjectRole::Admin, $other->roleOf($user));
        $this->assertSame(ProjectRole::Viewer, $this->project->roleOf($user));
    }

    public function test_the_same_person_cannot_be_added_twice(): void
    {
        $admin = $this->member(ProjectRole::Admin);

        $this->actingAs($admin, 'web')
            ->postJson($this->url(), ['email' => $admin->email, 'role' => 'viewer'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_the_role_must_be_one_of_the_three(): void
    {
        $admin = $this->member(ProjectRole::Admin);

        $this->actingAs($admin, 'web')
            ->postJson($this->url(), ['email' => $admin->email, 'role' => 'boss'])
            ->assertJsonValidationErrors('role');
    }

    public function test_a_role_can_be_changed(): void
    {
        $admin = $this->member(ProjectRole::Admin);
        $viewer = $this->member(ProjectRole::Viewer);

        $this->actingAs($admin, 'web')
            ->patchJson($this->url(null, "/{$viewer->id}"), ['role' => 'operator'])
            ->assertOk()->assertJsonPath('role', 'operator');

        $this->assertSame(ProjectRole::Operator, $this->project->roleOf($viewer));
    }

    public function test_the_last_admin_cannot_be_demoted_but_one_of_two_can(): void
    {
        $first = $this->member(ProjectRole::Admin);
        $this->actingAs($first, 'web');

        $this->patchJson($this->url(null, "/{$first->id}"), ['role' => 'viewer'])
            ->assertUnprocessable()->assertJsonValidationErrors('role');

        $second = $this->member(ProjectRole::Admin);
        $this->patchJson($this->url(null, "/{$second->id}"), ['role' => 'viewer'])->assertOk();
    }

    public function test_changing_the_role_of_someone_who_is_not_a_member_is_a_404(): void
    {
        $admin = $this->member(ProjectRole::Admin);
        $stranger = User::factory()->create();

        $this->actingAs($admin, 'web')
            ->patchJson($this->url(null, "/{$stranger->id}"), ['role' => 'viewer'])->assertNotFound();
    }

    public function test_operators_viewers_and_outsiders_cannot_manage_members(): void
    {
        $operator = $this->member(ProjectRole::Operator);
        $viewer = $this->member(ProjectRole::Viewer);
        $outsider = User::factory()->create();

        foreach ([$operator, $viewer, $outsider] as $user) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($user, 'web');
            $this->getJson($this->url())->assertForbidden();
            $this->postJson($this->url(), ['email' => 'x@example.com', 'name' => 'X', 'role' => 'viewer', 'password' => 'first-pass-1'])->assertForbidden();
            $this->patchJson($this->url(null, "/{$viewer->id}"), ['role' => 'admin'])->assertForbidden();
        }
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_an_admin_of_one_project_manages_nothing_in_another(): void
    {
        $other = Project::factory()->create();
        $adminOfA = $this->member(ProjectRole::Admin);
        $victim = $this->member(ProjectRole::Viewer, $other);

        $this->actingAs($adminOfA, 'web');
        $this->getJson($this->url($other))->assertForbidden();
        $this->postJson($this->url($other), ['email' => 'x@example.com', 'name' => 'X', 'role' => 'admin', 'password' => 'first-pass-1'])->assertForbidden();
        $this->patchJson($this->url($other, "/{$victim->id}"), ['role' => 'admin'])->assertForbidden();
    }

    public function test_a_project_that_does_not_exist_answers_403_like_one_that_is_off_limits(): void
    {
        $admin = $this->member(ProjectRole::Admin);

        $this->actingAs($admin, 'web')->getJson('/api/projects/999999/members')->assertForbidden();
    }

    public function test_it_needs_a_session(): void
    {
        $this->getJson($this->url())->assertUnauthorized();
    }

    public function test_an_archived_project_keeps_its_members_unchanged(): void
    {
        $admin = $this->member(ProjectRole::Admin);
        $viewer = $this->member(ProjectRole::Viewer);
        $this->project->forceFill(['archived_at' => now()])->save();
        $this->actingAs($admin, 'web');

        $this->getJson($this->url())->assertOk();
        $this->postJson($this->url(), ['email' => 'x@example.com', 'name' => 'X', 'role' => 'viewer', 'password' => 'first-pass-1'])->assertStatus(423);
        $this->patchJson($this->url(null, "/{$viewer->id}"), ['role' => 'admin'])->assertStatus(423);
    }

    public function test_messages_come_in_spanish(): void
    {
        $admin = $this->member(ProjectRole::Admin);

        $this->actingAs($admin, 'web')->withHeader('Accept-Language', 'es')
            ->patchJson($this->url(null, "/{$admin->id}"), ['role' => 'viewer'])
            ->assertJsonPath('errors.role.0', 'Un proyecto necesita al menos un admin.');
    }
}
