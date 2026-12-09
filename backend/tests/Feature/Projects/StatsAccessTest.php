<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\User;
use App\Projects\Members;
use App\Projects\PermissionSync;
use App\Projects\ProjectRole;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Giving a member a statistics category on top of their role (ATB-14.1). */
class StatsAccessTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    private User $admin;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->admin = $this->member(ProjectRole::Admin);
        $this->operator = $this->member(ProjectRole::Operator);
        $this->actingAs($this->admin, 'web');
    }

    private function member(ProjectRole $role): User
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);

        return $user;
    }

    private function url(string $path = ''): string
    {
        return "/api/projects/{$this->project->id}/stats-access{$path}";
    }

    /** Whether the user holds the permission in the project, as the gate sees it. */
    private function can(User $user, string $permission): bool
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->project->id);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return Gate::forUser($user)->allows($permission);
    }

    public function test_it_lists_every_member_with_what_the_role_gives(): void
    {
        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('categories', ['stats.sales.view', 'stats.purchases.view', 'stats.inventory.view', 'stats.finance.view'])
            ->assertJsonCount(2, 'members')
            ->assertJsonFragment(['user_id' => $this->operator->id, 'role' => 'operator', 'granted' => [],
                'from_role' => ['stats.sales.view', 'stats.purchases.view', 'stats.inventory.view']]);
    }

    public function test_an_operator_gets_the_finance_statistics_on_top_of_the_role(): void
    {
        $this->assertFalse($this->can($this->operator, 'stats.finance.view'));

        $this->putJson($this->url("/{$this->operator->id}"), ['granted' => ['stats.finance.view']])
            ->assertOk()->assertJsonPath('granted', ['stats.finance.view']);

        $this->assertTrue($this->can($this->operator, 'stats.finance.view'));
        $this->assertTrue($this->can($this->operator, 'stats.sales.view'));
        $this->getJson($this->url())->assertJsonFragment(['user_id' => $this->operator->id, 'granted' => ['stats.finance.view']]);
    }

    public function test_the_grant_shows_in_the_permissions_the_screen_gets(): void
    {
        $this->putJson($this->url("/{$this->operator->id}"), ['granted' => ['stats.finance.view']])->assertOk();

        $this->actingAs($this->operator, 'web');
        $this->getJson("/api/projects/{$this->project->id}")->assertOk()
            ->assertJson(fn ($json) => $json->where('permissions', fn ($list) => in_array('stats.finance.view', $list->all(), true))->etc());
    }

    public function test_a_grant_is_taken_back_and_does_not_touch_other_members_or_projects(): void
    {
        $other = $this->member(ProjectRole::Operator);
        $this->putJson($this->url("/{$this->operator->id}"), ['granted' => ['stats.finance.view']])->assertOk();
        $this->putJson($this->url("/{$this->operator->id}"), ['granted' => []])->assertOk()->assertJsonPath('granted', []);

        $this->assertFalse($this->can($this->operator, 'stats.finance.view'));
        $this->assertFalse($this->can($other, 'stats.finance.view'));
    }

    public function test_what_the_role_already_gives_is_not_stored_as_a_grant(): void
    {
        $this->putJson($this->url("/{$this->operator->id}"), ['granted' => ['stats.sales.view', 'stats.finance.view']])
            ->assertOk()->assertJsonPath('granted', ['stats.finance.view']);
    }

    public function test_only_statistics_categories_are_accepted(): void
    {
        $this->putJson($this->url("/{$this->operator->id}"), ['granted' => ['members.manage']])->assertStatus(422);
        $this->putJson($this->url("/{$this->operator->id}"), [])->assertStatus(422);
        $this->assertFalse($this->can($this->operator, 'members.manage'));
    }

    public function test_only_the_admin_of_the_project_manages_it(): void
    {
        $this->actingAs($this->operator, 'web');
        $this->getJson($this->url())->assertForbidden();
        $this->putJson($this->url("/{$this->operator->id}"), ['granted' => ['stats.finance.view']])->assertForbidden();
        $this->assertFalse($this->can($this->operator, 'stats.finance.view'));
    }

    public function test_a_user_who_is_not_a_member_is_not_found(): void
    {
        $stranger = User::factory()->create();

        $this->putJson($this->url("/{$stranger->id}"), ['granted' => ['stats.finance.view']])->assertNotFound();
    }

    public function test_grants_and_removals_are_in_the_audit_log(): void
    {
        $this->putJson($this->url("/{$this->operator->id}"), ['granted' => ['stats.finance.view']])->assertOk();
        $this->putJson($this->url("/{$this->operator->id}"), ['granted' => []])->assertOk();

        $this->assertSame(['created', 'deleted'], Activity::query()->where('log_name', 'permission_grants')
            ->orderBy('id')->pluck('event')->all());
    }

    public function test_the_grant_survives_a_role_change_and_a_full_sync_but_not_leaving_the_project(): void
    {
        $this->putJson($this->url("/{$this->operator->id}"), ['granted' => ['stats.finance.view']])->assertOk();

        app(Members::class)->changeRole($this->project, $this->operator, ProjectRole::Viewer);
        $this->assertTrue($this->can($this->operator, 'stats.finance.view'));

        app(PermissionSync::class)->all();
        $this->assertTrue($this->can($this->operator, 'stats.finance.view'));

        app(Members::class)->remove($this->project, $this->operator);
        $this->assertDatabaseMissing('permission_grants', ['user_id' => $this->operator->id]);
    }

    public function test_a_grant_in_one_project_does_not_reach_another(): void
    {
        $other = Project::factory()->create();
        app(Members::class)->add($other, $this->operator, ProjectRole::Operator);
        $this->putJson($this->url("/{$this->operator->id}"), ['granted' => ['stats.finance.view']])->assertOk();

        app(PermissionRegistrar::class)->setPermissionsTeamId($other->id);
        $this->operator->unsetRelation('roles')->unsetRelation('permissions');
        $this->assertFalse(Gate::forUser($this->operator)->allows('stats.finance.view'));
    }
}
