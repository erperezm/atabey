<?php

namespace Tests\Feature\Catalog;

use App\Audit\Activity;
use App\Models\Category;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Product categories: who manages them, unique names per project and isolation (ATB-3.1). */
class CategoryTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
    }

    private function as(ProjectRole $role, ?Project $project = null): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($project ?? $this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $suffix = '', ?Project $project = null): string
    {
        return '/api/projects/'.($project ?? $this->project)->id.'/categories'.$suffix;
    }

    private function make(string $name, ?Project $project = null): Category
    {
        return app(CurrentProject::class)->runAs($project ?? $this->project, fn () => Category::query()->create(['name' => $name]));
    }

    public function test_the_list_is_alphabetical_and_only_has_the_categories_of_the_project(): void
    {
        $this->make('Organic fertilizers');
        $this->make('Fungicides');
        $this->make('Seeds', Project::factory()->create());

        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.name', 'Fungicides')
            ->assertJsonPath('1.name', 'Organic fertilizers');
    }

    public function test_an_operator_creates_and_renames_a_category(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), ['name' => '  Fertilizers '])
            ->assertCreated()->assertJsonPath('name', 'Fertilizers')->json('id');

        $this->patchJson($this->url("/{$id}"), ['name' => 'Chemical fertilizers'])
            ->assertOk()->assertJsonPath('name', 'Chemical fertilizers');
    }

    public function test_a_viewer_cannot_create_or_rename(): void
    {
        $category = $this->make('Fungicides');

        $this->as(ProjectRole::Viewer)->postJson($this->url(), ['name' => 'Seeds'])->assertForbidden();
        $this->patchJson($this->url("/{$category->id}"), ['name' => 'Seeds'])->assertForbidden();
    }

    public function test_only_the_admin_deletes(): void
    {
        $category = $this->make('Fungicides');

        $this->as(ProjectRole::Operator)->deleteJson($this->url("/{$category->id}"))->assertForbidden();
        $this->as(ProjectRole::Admin)->deleteJson($this->url("/{$category->id}"))->assertNoContent();

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_names_are_unique_per_project_ignoring_case_but_can_repeat_across_projects(): void
    {
        $this->make('Fungicides');
        $this->make('Fungicides', Project::factory()->create());

        $this->as(ProjectRole::Operator)->postJson($this->url(), ['name' => 'FUNGICIDES'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_renaming_to_its_own_name_is_allowed_but_not_to_another_one(): void
    {
        $fungicides = $this->make('Fungicides');
        $this->make('Seeds');

        $this->as(ProjectRole::Operator)->patchJson($this->url("/{$fungicides->id}"), ['name' => 'Fungicides'])->assertOk();
        $this->patchJson($this->url("/{$fungicides->id}"), ['name' => 'seeds'])->assertUnprocessable();
    }

    public function test_the_name_is_required_and_has_a_limit(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), ['name' => '   '])->assertUnprocessable();
        $this->postJson($this->url(), ['name' => str_repeat('a', 81)])->assertUnprocessable();
    }

    public function test_a_category_of_another_project_cannot_be_reached_through_this_one(): void
    {
        $foreign = $this->make('Seeds', Project::factory()->create());

        $this->as(ProjectRole::Admin)->patchJson($this->url("/{$foreign->id}"), ['name' => 'X'])->assertNotFound();
        $this->deleteJson($this->url("/{$foreign->id}"))->assertNotFound();
        $this->assertDatabaseHas('categories', ['id' => $foreign->id, 'name' => 'Seeds']);
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/categories');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/categories', ['name' => 'X']);
    }

    public function test_changes_go_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), ['name' => 'Seeds'])->json('id');
        $this->patchJson($this->url("/{$id}"), ['name' => 'Grains']);

        $events = Activity::query()->where('log_name', 'categories')->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'updated'], $events);
    }
}
