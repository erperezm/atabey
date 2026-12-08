<?php

namespace Tests\Feature\Warehouse;

use App\Audit\Activity;
use App\Models\Location;
use App\Models\Project;
use App\Models\User;
use App\Models\Warehouse;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Warehouse\DefaultLocation;
use App\Warehouse\DefaultWarehouse;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Warehouse locations: the general one every project has, roles, uniqueness, isolation (ATB-7.1). */
class LocationTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $suffix = ''): string
    {
        return "/api/projects/{$this->project->id}/locations{$suffix}";
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function make(array $attributes, ?Project $project = null): Location
    {
        $project ??= $this->project;

        return app(CurrentProject::class)->runAs(
            $project,
            fn () => Location::query()->create($attributes + ['warehouse_id' => $this->mainWarehouse($project)]),
        );
    }

    private function mainWarehouse(?Project $project = null): int
    {
        return app(DefaultWarehouse::class)->ensureFor($project ?? $this->project)->id;
    }

    public function test_every_project_starts_with_a_general_location(): void
    {
        $locations = app(CurrentProject::class)->runAs($this->project, fn () => Location::query()->get());

        $this->assertCount(1, $locations);
        $this->assertSame('General', $locations[0]->name);
        $this->assertTrue($locations[0]->is_default);
        $this->assertTrue($locations[0]->active);
    }

    public function test_the_general_location_is_created_once(): void
    {
        $service = app(DefaultLocation::class);

        $this->assertTrue($service->ensureFor($this->project)->is($service->ensureFor($this->project)));
    }

    public function test_the_list_shows_the_general_one_first_then_alphabetical(): void
    {
        $this->make(['name' => 'Zeta shelf']);
        $this->make(['name' => 'Annex', 'description' => 'Behind the office']);
        $this->make(['name' => 'Foreign'], Project::factory()->create());
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url())->assertOk()
            ->assertJsonCount(3)
            ->assertJsonPath('0.name', 'General')->assertJsonPath('0.is_default', true)
            ->assertJsonPath('1.name', 'Annex')->assertJsonPath('1.description', 'Behind the office')
            ->assertJsonPath('2.name', 'Zeta shelf');
    }

    public function test_the_admin_defines_a_location(): void
    {
        $this->as(ProjectRole::Admin)->postJson($this->url(), ['warehouse_id' => $this->mainWarehouse(), 'name' => '  Aisle 3 ', 'description' => ''])
            ->assertCreated()
            ->assertJsonPath('name', 'Aisle 3')->assertJsonPath('description', null)
            ->assertJsonPath('is_default', false)->assertJsonPath('active', true);
    }

    public function test_a_name_can_repeat_in_another_warehouse_and_the_warehouse_cannot_change(): void
    {
        $other = app(CurrentProject::class)->runAs($this->project, fn () => Warehouse::query()->create(['name' => 'Annex building']));
        $aisle = $this->make(['name' => 'Aisle 1']);
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url(), ['warehouse_id' => $this->mainWarehouse(), 'name' => 'Aisle 1'])->assertJsonValidationErrors('name');
        $this->postJson($this->url(), ['warehouse_id' => $other->id, 'name' => 'Aisle 1'])
            ->assertCreated()->assertJsonPath('warehouse_id', $other->id);
        $this->patchJson($this->url("/{$aisle->id}"), ['warehouse_id' => $other->id, 'name' => 'Aisle 1'])
            ->assertJsonValidationErrors('warehouse_id');
        $this->getJson($this->url("?warehouse_id={$other->id}"))->assertJsonCount(2); // General + Aisle 1
    }

    public function test_the_warehouse_must_be_of_the_project(): void
    {
        $foreign = app(DefaultWarehouse::class)->ensureFor(Project::factory()->create());
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url(), ['name' => 'Annex'])->assertJsonValidationErrors('warehouse_id');
        $this->postJson($this->url(), ['warehouse_id' => $foreign->id, 'name' => 'Annex'])->assertJsonValidationErrors('warehouse_id');
    }

    public function test_the_name_is_required_and_unique_in_the_project_only(): void
    {
        $this->make(['name' => 'Annex']);
        $this->make(['name' => 'Aisle 3'], Project::factory()->create());
        $this->as(ProjectRole::Admin);

        $warehouse = ['warehouse_id' => $this->mainWarehouse()];

        $this->postJson($this->url(), $warehouse + ['name' => ''])->assertJsonValidationErrors('name');
        $this->postJson($this->url(), $warehouse + ['name' => 'Annex'])->assertJsonValidationErrors('name');
        $this->postJson($this->url(), $warehouse + ['name' => 'General'])->assertJsonValidationErrors('name');
        $this->postJson($this->url(), $warehouse + ['name' => 'Aisle 3'])->assertCreated();
    }

    public function test_a_location_can_be_renamed_deactivated_and_deleted(): void
    {
        $location = $this->make(['name' => 'Annex']);
        $this->as(ProjectRole::Admin);

        $this->patchJson($this->url("/{$location->id}"), ['name' => 'Annex', 'description' => 'New', 'active' => false])
            ->assertOk()->assertJsonPath('active', false)->assertJsonPath('description', 'New');
        $this->deleteJson($this->url("/{$location->id}"))->assertNoContent();
        $this->assertDatabaseMissing('locations', ['id' => $location->id]);
    }

    public function test_the_general_location_can_be_renamed_but_not_deleted_or_deactivated(): void
    {
        $this->as(ProjectRole::Admin);
        $general = $this->getJson($this->url())->json('0');

        $this->patchJson($this->url("/{$general['id']}"), ['name' => 'Main', 'active' => false])
            ->assertOk()->assertJsonPath('name', 'Main')->assertJsonPath('active', true)->assertJsonPath('is_default', true);
        $this->deleteJson($this->url("/{$general['id']}"))->assertStatus(409)
            ->assertJsonPath('message', 'This is the project\'s general location. It can be renamed, but it cannot be deleted or deactivated.');
        $this->assertDatabaseHas('locations', ['id' => $general['id']]);
    }

    public function test_everyone_reads_but_only_the_admin_changes(): void
    {
        $location = $this->make(['name' => 'Annex']);

        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk();
        $this->postJson($this->url(), ['warehouse_id' => $this->mainWarehouse(), 'name' => 'New'])->assertForbidden();
        $this->as(ProjectRole::Operator)->getJson($this->url())->assertOk();
        $this->postJson($this->url(), ['warehouse_id' => $this->mainWarehouse(), 'name' => 'New'])->assertForbidden();
        $this->patchJson($this->url("/{$location->id}"), ['name' => 'Other'])->assertForbidden();
        $this->deleteJson($this->url("/{$location->id}"))->assertForbidden();
    }

    public function test_a_location_of_another_project_cannot_be_reached(): void
    {
        $foreign = $this->make(['name' => 'Elsewhere'], Project::factory()->create());
        $this->as(ProjectRole::Admin);

        $this->patchJson($this->url("/{$foreign->id}"), ['name' => 'Mine'])->assertNotFound();
        $this->deleteJson($this->url("/{$foreign->id}"))->assertNotFound();
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/locations');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/locations', ['warehouse_id' => 1, 'name' => 'X']);
    }

    public function test_changes_go_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->postJson($this->url(), ['warehouse_id' => $this->mainWarehouse(), 'name' => 'Annex'])->json('id');
        $this->patchJson($this->url("/{$id}"), ['name' => 'Annex 2']);

        $events = Activity::query()->where('log_name', 'locations')->where('subject_id', $id)->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'updated'], $events);
    }
}
