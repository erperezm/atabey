<?php

namespace Tests\Feature\Catalog;

use App\Audit\Activity;
use App\Models\Category;
use App\Models\Product;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Products: fields, permissions, unique codes that are never reused, isolation (ATB-3.3). */
class ProductTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    private Category $category;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        [$this->category, $this->unit] = $this->catalogOf($this->project);
    }

    /**
     * @return array{Category, Unit}
     */
    private function catalogOf(Project $project): array
    {
        return app(CurrentProject::class)->runAs($project, fn () => [
            Category::query()->create(['name' => 'Fungicides']),
            Unit::query()->create(['name' => 'Bottle', 'symbol' => 'btl']),
        ]);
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
        return "/api/projects/{$this->project->id}/products{$suffix}";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function data(array $overrides = []): array
    {
        return array_merge([
            'code' => 'FUN-001',
            'name' => 'Copper fungicide 100 ml',
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'weight_per_unit' => '0.120',
            'itbis_applies' => true,
            'tracks_expiry' => true,
            'min_stock' => '10',
            'profit_percent' => null,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function make(array $overrides = [], ?Project $project = null): Product
    {
        $project ??= $this->project;
        [$category, $unit] = $project->is($this->project) ? [$this->category, $this->unit] : $this->catalogOf($project);

        return app(CurrentProject::class)->runAs($project, fn () => Product::query()->create(array_merge(
            $this->data(['category_id' => $category->id, 'unit_id' => $unit->id]),
            $overrides,
        )));
    }

    public function test_an_operator_creates_a_product_and_reads_it_back_with_category_and_unit(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data(['code' => ' FUN-001 ']))
            ->assertCreated()
            ->assertJsonPath('code', 'FUN-001')
            ->assertJsonPath('category.name', 'Fungicides')
            ->assertJsonPath('unit.symbol', 'btl')
            ->assertJsonPath('weight_per_unit', '0.120')
            ->assertJsonPath('active', true)
            ->json('id');

        $this->getJson($this->url("/{$id}"))->assertOk()->assertJsonPath('name', 'Copper fungicide 100 ml');
    }

    public function test_the_list_is_by_code_and_only_has_the_products_of_the_project(): void
    {
        $this->make(['code' => 'B']);
        $this->make(['code' => 'A']);
        $this->make(['code' => 'Z'], Project::factory()->create());

        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.code', 'A')->assertJsonPath('data.1.code', 'B')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_the_list_carries_the_packagings_only_when_asked(): void
    {
        $product = $this->make(['code' => 'A']);
        app(CurrentProject::class)->runAs($this->project, fn () => $product->packagings()->create(['name' => 'Box of 10', 'factor' => '10']));
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url())->assertOk()->assertJsonMissingPath('data.0.packagings');
        $this->getJson($this->url('?with_packagings=1'))->assertOk()
            ->assertJsonPath('data.0.packagings.0.name', 'Box of 10')
            ->assertJsonPath('data.0.packagings.0.factor', '10.000');
    }

    public function test_an_operator_edits_and_deactivates_a_product(): void
    {
        $product = $this->make();

        $this->as(ProjectRole::Operator)
            ->patchJson($this->url("/{$product->id}"), $this->data(['name' => 'New name', 'active' => false, 'profit_percent' => '45']))
            ->assertOk()->assertJsonPath('name', 'New name')->assertJsonPath('active', false)->assertJsonPath('profit_percent', '45.00');

        $this->getJson($this->url())->assertJsonCount(1, 'data');
    }

    public function test_a_viewer_cannot_create_or_edit_and_an_operator_cannot_delete(): void
    {
        $product = $this->make();

        $this->as(ProjectRole::Viewer)->postJson($this->url(), $this->data(['code' => 'X']))->assertForbidden();
        $this->patchJson($this->url("/{$product->id}"), $this->data())->assertForbidden();
        $this->as(ProjectRole::Operator)->deleteJson($this->url("/{$product->id}"))->assertForbidden();
    }

    public function test_a_deleted_product_disappears_but_its_code_cannot_be_reused(): void
    {
        $product = $this->make(['code' => 'OLD']);

        $this->as(ProjectRole::Admin)->deleteJson($this->url("/{$product->id}"))->assertNoContent();

        $this->getJson($this->url())->assertJsonCount(0, 'data');
        $this->getJson($this->url("/{$product->id}"))->assertNotFound();
        $this->postJson($this->url(), $this->data(['code' => 'old']))
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_the_code_is_unique_per_project_but_can_repeat_in_another_project(): void
    {
        $this->make(['code' => 'A1']);
        $this->make(['code' => 'A1'], Project::factory()->create());

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data(['code' => 'a1']))
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_a_product_can_keep_its_own_code_when_edited(): void
    {
        $product = $this->make(['code' => 'A1']);

        $this->as(ProjectRole::Operator)->patchJson($this->url("/{$product->id}"), $this->data(['code' => 'A1']))->assertOk();
    }

    public function test_required_fields_and_limits(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), [])->assertUnprocessable()->assertJsonValidationErrors(
            ['code', 'name', 'category_id', 'unit_id', 'itbis_applies', 'tracks_expiry', 'min_stock'],
        );
        $this->postJson($this->url(), $this->data(['code' => 'has space']))->assertJsonValidationErrors('code');
        $this->postJson($this->url(), $this->data(['min_stock' => -1]))->assertJsonValidationErrors('min_stock');
        $this->postJson($this->url(), $this->data(['weight_per_unit' => -1]))->assertJsonValidationErrors('weight_per_unit');
        $this->postJson($this->url(), $this->data(['profit_percent' => 1001]))->assertJsonValidationErrors('profit_percent');
    }

    public function test_the_margin_method_refuses_a_percentage_of_one_hundred_or_more(): void
    {
        $this->as(ProjectRole::Operator);

        $this->project->forceFill(['profit_method' => 'margin'])->save();
        $this->postJson($this->url(), $this->data(['profit_percent' => 100]))->assertJsonValidationErrors('profit_percent');

        $this->project->forceFill(['profit_method' => 'markup'])->save();
        $this->postJson($this->url(), $this->data(['profit_percent' => 100]))->assertCreated();
    }

    public function test_category_and_unit_must_belong_to_this_project(): void
    {
        [$foreignCategory, $foreignUnit] = $this->catalogOf(Project::factory()->create());

        $this->as(ProjectRole::Operator)
            ->postJson($this->url(), $this->data(['category_id' => $foreignCategory->id, 'unit_id' => $foreignUnit->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id', 'unit_id']);
    }

    public function test_a_category_or_unit_with_products_cannot_be_deleted_even_when_the_product_was_deleted(): void
    {
        $product = $this->make();
        $this->as(ProjectRole::Admin);

        $this->deleteJson("/api/projects/{$this->project->id}/categories/{$this->category->id}")->assertStatus(409);
        $this->deleteJson("/api/projects/{$this->project->id}/units/{$this->unit->id}")->assertStatus(409);

        $this->deleteJson($this->url("/{$product->id}"))->assertNoContent();
        $this->deleteJson("/api/projects/{$this->project->id}/categories/{$this->category->id}")->assertStatus(409);
        $this->assertDatabaseHas('categories', ['id' => $this->category->id]);
    }

    public function test_a_product_of_another_project_cannot_be_reached_through_this_one(): void
    {
        $foreign = $this->make(['code' => 'F'], Project::factory()->create());

        $this->as(ProjectRole::Admin)->getJson($this->url("/{$foreign->id}"))->assertNotFound();
        $this->patchJson($this->url("/{$foreign->id}"), $this->data())->assertNotFound();
        $this->deleteJson($this->url("/{$foreign->id}"))->assertNotFound();
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/products');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/products', $this->data());
        $this->assertProjectIsolated('GET', '/api/projects/{project}/products/1');
    }

    public function test_changes_go_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), $this->data())->json('id');
        $this->patchJson($this->url("/{$id}"), $this->data(['name' => 'Renamed']));

        $events = Activity::query()->where('log_name', 'products')->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'updated'], $events);
    }
}
