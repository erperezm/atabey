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
use App\Warehouse\DefaultWarehouse;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Warehouses: the main one every project has, roles, uniqueness, isolation (ATB-7.1). */
class WarehouseTest extends TestCase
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
        return "/api/projects/{$this->project->id}/warehouses{$suffix}";
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function make(array $attributes, ?Project $project = null): Warehouse
    {
        return app(CurrentProject::class)->runAs($project ?? $this->project, fn () => Warehouse::query()->create($attributes));
    }

    public function test_every_project_starts_with_a_main_warehouse_that_has_a_general_location(): void
    {
        $warehouses = app(CurrentProject::class)->runAs($this->project, fn () => Warehouse::query()->with('locations')->get());

        $this->assertCount(1, $warehouses);
        $this->assertSame('Main warehouse', $warehouses[0]->name);
        $this->assertTrue($warehouses[0]->is_default);
        $this->assertSame(['General'], $warehouses[0]->locations->pluck('name')->all());
        $this->assertSame($warehouses[0]->id, app(DefaultWarehouse::class)->ensureFor($this->project)->id);
    }

    public function test_the_list_shows_the_main_one_first_then_alphabetical(): void
    {
        $this->make(['name' => 'Zeta']);
        $this->make(['name' => 'Annex']);
        $this->make(['name' => 'Foreign'], Project::factory()->create());
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url())->assertOk()->assertJsonCount(3)
            ->assertJsonPath('0.is_default', true)->assertJsonPath('1.name', 'Annex')->assertJsonPath('2.name', 'Zeta');
    }

    public function test_a_new_warehouse_gets_its_own_general_location(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->postJson($this->url(), ['name' => '  Annex ', 'description' => ''])
            ->assertCreated()->assertJsonPath('name', 'Annex')->assertJsonPath('description', null)
            ->assertJsonPath('is_default', false)->assertJsonPath('active', true)->json('id');

        $locations = app(CurrentProject::class)->runAs($this->project, fn () => Location::query()->where('warehouse_id', $id)->get());
        $this->assertCount(1, $locations);
        $this->assertTrue($locations[0]->is_default);
    }

    public function test_the_name_is_required_and_unique_in_the_project_only(): void
    {
        $this->make(['name' => 'Annex'], Project::factory()->create());
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url(), ['name' => ''])->assertJsonValidationErrors('name');
        $this->postJson($this->url(), ['name' => 'Main warehouse'])->assertJsonValidationErrors('name');
        $this->postJson($this->url(), ['name' => 'Annex'])->assertCreated();
    }

    public function test_a_warehouse_can_be_renamed_deactivated_and_deleted_with_its_general_location(): void
    {
        $warehouse = $this->make(['name' => 'Annex']);
        $this->as(ProjectRole::Admin);

        $this->patchJson($this->url("/{$warehouse->id}"), ['name' => 'Annex 2', 'active' => false])
            ->assertOk()->assertJsonPath('active', false)->assertJsonPath('name', 'Annex 2');
        $this->deleteJson($this->url("/{$warehouse->id}"))->assertNoContent();
        $this->assertDatabaseMissing('warehouses', ['id' => $warehouse->id]);
        $this->assertDatabaseMissing('locations', ['warehouse_id' => $warehouse->id]);
    }

    public function test_a_warehouse_with_locations_of_its_own_is_not_deleted(): void
    {
        $warehouse = $this->make(['name' => 'Annex']);
        app(CurrentProject::class)->runAs($this->project, fn () => Location::query()->create(['warehouse_id' => $warehouse->id, 'name' => 'Aisle 1']));
        $this->as(ProjectRole::Admin);

        $this->deleteJson($this->url("/{$warehouse->id}"))->assertStatus(409)
            ->assertJsonPath('message', 'This warehouse still has locations. Delete them first.');
        $this->assertDatabaseHas('warehouses', ['id' => $warehouse->id]);
    }

    public function test_the_main_warehouse_can_be_renamed_but_not_deleted_or_deactivated(): void
    {
        $this->as(ProjectRole::Admin);
        $main = $this->getJson($this->url())->json('0');

        $this->patchJson($this->url("/{$main['id']}"), ['name' => 'Home', 'active' => false])
            ->assertOk()->assertJsonPath('name', 'Home')->assertJsonPath('active', true);
        $this->deleteJson($this->url("/{$main['id']}"))->assertStatus(409);
        $this->assertDatabaseHas('warehouses', ['id' => $main['id']]);
    }

    public function test_a_member_chooses_their_own_warehouse(): void
    {
        $annex = $this->make(['name' => 'Annex']);
        $off = $this->make(['name' => 'Old', 'active' => false]);
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url())->assertJsonPath('0.is_mine', true); // the main one, by default
        $this->putJson($this->url('/mine'), ['warehouse_id' => $annex->id])->assertOk()->assertJsonPath('is_mine', true);
        $mine = collect($this->getJson($this->url())->json())->where('is_mine', true)->pluck('name')->all();
        $this->assertSame(['Annex'], $mine);

        $this->putJson($this->url('/mine'), ['warehouse_id' => $off->id])->assertStatus(422);
        $this->putJson($this->url('/mine'), [])->assertJsonValidationErrors('warehouse_id');

        // Deleting it sends the member back to the main warehouse.
        $this->as(ProjectRole::Admin);
        $this->deleteJson($this->url("/{$annex->id}"))->assertNoContent();
    }

    public function test_everyone_reads_but_only_the_admin_changes(): void
    {
        $warehouse = $this->make(['name' => 'Annex']);

        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk();
        $this->postJson($this->url(), ['name' => 'New'])->assertForbidden();
        $this->as(ProjectRole::Operator)->getJson($this->url())->assertOk();
        $this->postJson($this->url(), ['name' => 'New'])->assertForbidden();
        $this->patchJson($this->url("/{$warehouse->id}"), ['name' => 'Other'])->assertForbidden();
        $this->deleteJson($this->url("/{$warehouse->id}"))->assertForbidden();
    }

    public function test_a_warehouse_of_another_project_cannot_be_reached(): void
    {
        $foreign = $this->make(['name' => 'Elsewhere'], Project::factory()->create());
        $this->as(ProjectRole::Admin);

        $this->patchJson($this->url("/{$foreign->id}"), ['name' => 'Mine'])->assertNotFound();
        $this->deleteJson($this->url("/{$foreign->id}"))->assertNotFound();
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/warehouses');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/warehouses', ['name' => 'X']);
    }

    public function test_changes_go_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->postJson($this->url(), ['name' => 'Annex'])->json('id');
        $this->patchJson($this->url("/{$id}"), ['name' => 'Annex 2']);

        $events = Activity::query()->where('log_name', 'warehouses')->where('subject_id', $id)->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'updated'], $events);
    }
}
