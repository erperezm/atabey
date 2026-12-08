<?php

namespace Tests\Feature\Catalog;

use App\Audit\Activity;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Units of measure: who manages them, unique names and symbols per project, isolation (ATB-3.2). */
class UnitTest extends TestCase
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
        return "/api/projects/{$this->project->id}/units{$suffix}";
    }

    private function make(string $name, string $symbol, ?Project $project = null): Unit
    {
        return app(CurrentProject::class)->runAs(
            $project ?? $this->project,
            fn () => Unit::query()->create(['name' => $name, 'symbol' => $symbol]),
        );
    }

    public function test_the_list_is_alphabetical_and_only_has_the_units_of_the_project(): void
    {
        $this->make('Liter', 'L');
        $this->make('Bag', 'bag');
        $this->make('Gallon', 'gal', Project::factory()->create());

        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.name', 'Bag')
            ->assertJsonPath('1.symbol', 'L');
    }

    public function test_an_operator_creates_and_edits_a_unit(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), ['name' => ' Kilogram ', 'symbol' => ' kg '])
            ->assertCreated()->assertJsonPath('name', 'Kilogram')->assertJsonPath('symbol', 'kg')->json('id');

        $this->patchJson($this->url("/{$id}"), ['name' => 'Kilo', 'symbol' => 'kg'])
            ->assertOk()->assertJsonPath('name', 'Kilo');
    }

    public function test_a_viewer_cannot_create_or_edit(): void
    {
        $unit = $this->make('Bag', 'bag');

        $this->as(ProjectRole::Viewer)->postJson($this->url(), ['name' => 'Liter', 'symbol' => 'L'])->assertForbidden();
        $this->patchJson($this->url("/{$unit->id}"), ['name' => 'Sack', 'symbol' => 'sk'])->assertForbidden();
    }

    public function test_only_the_admin_deletes(): void
    {
        $unit = $this->make('Bag', 'bag');

        $this->as(ProjectRole::Operator)->deleteJson($this->url("/{$unit->id}"))->assertForbidden();
        $this->as(ProjectRole::Admin)->deleteJson($this->url("/{$unit->id}"))->assertNoContent();

        $this->assertDatabaseMissing('units', ['id' => $unit->id]);
    }

    public function test_name_and_symbol_are_unique_per_project_ignoring_case_but_can_repeat_across_projects(): void
    {
        $this->make('Kilogram', 'kg');
        $this->make('Kilogram', 'kg', Project::factory()->create());

        $this->as(ProjectRole::Operator)->postJson($this->url(), ['name' => 'KILOGRAM', 'symbol' => 'k'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson($this->url(), ['name' => 'Kilo', 'symbol' => 'KG'])
            ->assertUnprocessable()->assertJsonValidationErrors('symbol');
    }

    public function test_a_unit_can_keep_its_own_name_and_symbol_when_edited(): void
    {
        $unit = $this->make('Kilogram', 'kg');
        $this->make('Liter', 'L');

        $this->as(ProjectRole::Operator)->patchJson($this->url("/{$unit->id}"), ['name' => 'Kilogram', 'symbol' => 'kg'])->assertOk();
        $this->patchJson($this->url("/{$unit->id}"), ['name' => 'Kilogram', 'symbol' => 'l'])->assertUnprocessable();
    }

    public function test_name_and_symbol_are_required_and_limited(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), ['name' => 'Bag'])->assertUnprocessable();
        $this->postJson($this->url(), ['name' => str_repeat('a', 61), 'symbol' => 'a'])->assertUnprocessable();
        $this->postJson($this->url(), ['name' => 'Bag', 'symbol' => str_repeat('a', 13)])->assertUnprocessable();
    }

    public function test_a_unit_of_another_project_cannot_be_reached_through_this_one(): void
    {
        $foreign = $this->make('Gallon', 'gal', Project::factory()->create());

        $this->as(ProjectRole::Admin)->patchJson($this->url("/{$foreign->id}"), ['name' => 'X', 'symbol' => 'x'])->assertNotFound();
        $this->deleteJson($this->url("/{$foreign->id}"))->assertNotFound();
        $this->assertDatabaseHas('units', ['id' => $foreign->id, 'name' => 'Gallon']);
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/units');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/units', ['name' => 'X', 'symbol' => 'x']);
    }

    public function test_changes_go_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), ['name' => 'Bag', 'symbol' => 'bag'])->json('id');
        $this->patchJson($this->url("/{$id}"), ['name' => 'Sack', 'symbol' => 'bag']);

        $events = Activity::query()->where('log_name', 'units')->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'updated'], $events);
    }
}
