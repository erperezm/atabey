<?php

namespace Tests\Feature\Projects;

use App\Models\User;
use App\Projects\ProjectRole;
use Illuminate\Database\QueryException;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

class ProjectMembershipTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    public function test_a_member_sees_the_project_and_their_role(): void
    {
        $project = $this->makeProject('Fertilizers');
        $this->actingAs($this->makeMember($project, ProjectRole::Operator));

        $this->getJson("/api/projects/{$project->id}")
            ->assertOk()
            ->assertExactJson(['id' => $project->id, 'name' => 'Fertilizers', 'role' => 'operator']);
    }

    public function test_the_same_user_can_have_a_different_role_in_each_project(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $user = $this->makeMember($a, ProjectRole::Admin);
        $b->members()->attach($user, ['role' => ProjectRole::Viewer->value]);
        $this->actingAs($user);

        $this->getJson("/api/projects/{$a->id}")->assertJsonPath('role', 'admin');
        $this->getJson("/api/projects/{$b->id}")->assertJsonPath('role', 'viewer');
    }

    public function test_the_membership_check_is_reusable_for_any_endpoint(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}');
    }

    public function test_a_user_that_is_not_a_member_gets_403(): void
    {
        $mine = $this->makeProject('Mine');
        $theirs = $this->makeProject('Theirs');
        $this->actingAs($this->makeMember($mine));

        $this->getJson("/api/projects/{$theirs->id}")
            ->assertForbidden()
            ->assertJsonPath('message', __('errors.forbidden'));
    }

    public function test_a_project_that_does_not_exist_answers_like_one_the_user_cannot_enter(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/projects/999999')->assertForbidden();
        $this->getJson('/api/projects/not-a-number')->assertForbidden();
    }

    public function test_a_platform_admin_still_needs_a_membership(): void
    {
        $project = $this->makeProject();
        $admin = User::factory()->create();
        $admin->forceFill(['is_platform_admin' => true])->save();
        $this->actingAs($admin);

        $this->getJson("/api/projects/{$project->id}")->assertForbidden();
    }

    public function test_an_anonymous_caller_gets_401(): void
    {
        $project = $this->makeProject();

        $this->getJson("/api/projects/{$project->id}")->assertUnauthorized();
    }

    public function test_removing_a_membership_closes_the_door(): void
    {
        $project = $this->makeProject();
        $user = $this->makeMember($project);
        $this->actingAs($user);
        $this->getJson("/api/projects/{$project->id}")->assertOk();

        $project->members()->detach($user);

        $this->getJson("/api/projects/{$project->id}")->assertForbidden();
    }

    public function test_a_user_has_one_role_per_project(): void
    {
        $project = $this->makeProject();
        $user = $this->makeMember($project);

        $this->expectException(QueryException::class);
        $project->members()->attach($user, ['role' => ProjectRole::Admin->value]);
    }
}
