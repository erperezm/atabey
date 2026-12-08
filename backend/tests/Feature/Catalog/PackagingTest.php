<?php

namespace Tests\Feature\Catalog;

use App\Audit\Activity;
use App\Models\Category;
use App\Models\Packaging;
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

/** Packagings of a product: who edits them, rules and isolation (ATB-3.6). */
class PackagingTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->product = $this->makeProduct($this->project, 'P1');
    }

    private function makeProduct(Project $project, string $code): Product
    {
        return app(CurrentProject::class)->runAs($project, function () use ($code): Product {
            $category = Category::query()->firstOrCreate(['name' => 'Fungicides']);
            $unit = Unit::query()->firstOrCreate(['name' => 'Bottle'], ['symbol' => 'btl']);

            return Product::query()->create([
                'code' => $code, 'name' => 'Copper 100 ml', 'category_id' => $category->id, 'unit_id' => $unit->id,
                'itbis_applies' => true, 'tracks_expiry' => false, 'min_stock' => 0,
            ]);
        });
    }

    private function makePackaging(Product $product, string $name = 'Box', string $factor = '10'): Packaging
    {
        return app(CurrentProject::class)->runAs(
            Project::query()->findOrFail($product->project_id),
            fn () => $product->packagings()->create(['name' => $name, 'factor' => $factor]),
        );
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $suffix = '', ?Product $product = null): string
    {
        return "/api/projects/{$this->project->id}/products/".($product ?? $this->product)->id."/packagings{$suffix}";
    }

    private function productUrl(): string
    {
        return "/api/projects/{$this->project->id}/products/{$this->product->id}";
    }

    public function test_an_operator_adds_a_box_and_a_pallet_and_the_product_lists_them_smallest_first(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), ['name' => ' Pallet ', 'factor' => 500])
            ->assertCreated()->assertJsonPath('name', 'Pallet')->assertJsonPath('factor', '500.000')->assertJsonPath('sale_price', null);
        $this->postJson($this->url(), ['name' => 'Box', 'factor' => '10', 'sale_price' => '1250.5'])
            ->assertCreated()->assertJsonPath('sale_price', '1250.5000');

        $this->getJson($this->productUrl())->assertOk()
            ->assertJsonCount(2, 'packagings')
            ->assertJsonPath('packagings.0.name', 'Box')
            ->assertJsonPath('packagings.1.name', 'Pallet');
    }

    public function test_the_product_list_does_not_carry_packagings(): void
    {
        $this->makePackaging($this->product);

        $row = $this->as(ProjectRole::Viewer)->getJson("/api/projects/{$this->project->id}/products")->json('data.0');

        $this->assertArrayNotHasKey('packagings', $row);
    }

    public function test_an_operator_edits_and_removes_a_packaging(): void
    {
        $box = $this->makePackaging($this->product);
        $this->as(ProjectRole::Operator);

        $this->patchJson($this->url("/{$box->id}"), ['name' => 'Carton', 'factor' => 12, 'sale_price' => null])
            ->assertOk()->assertJsonPath('name', 'Carton')->assertJsonPath('factor', '12.000');
        $this->deleteJson($this->url("/{$box->id}"))->assertNoContent();

        $this->assertDatabaseMissing('packagings', ['id' => $box->id]);
    }

    public function test_a_viewer_reads_but_cannot_change_packagings(): void
    {
        $box = $this->makePackaging($this->product);
        $this->as(ProjectRole::Viewer)->getJson($this->productUrl())->assertJsonCount(1, 'packagings');

        $this->postJson($this->url(), ['name' => 'Pallet', 'factor' => 500])->assertForbidden();
        $this->patchJson($this->url("/{$box->id}"), ['name' => 'X', 'factor' => 5])->assertForbidden();
        $this->deleteJson($this->url("/{$box->id}"))->assertForbidden();
    }

    public function test_the_name_is_unique_per_product_ignoring_case_but_can_repeat_in_another_product(): void
    {
        $this->makePackaging($this->product, 'Box');
        $other = $this->makeProduct($this->project, 'P2');
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), ['name' => 'BOX', 'factor' => 20])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson($this->url('', $other), ['name' => 'Box', 'factor' => 20])->assertCreated();
    }

    public function test_a_packaging_can_keep_its_own_name_when_edited(): void
    {
        $box = $this->makePackaging($this->product, 'Box');
        $this->as(ProjectRole::Operator);

        $this->patchJson($this->url("/{$box->id}"), ['name' => 'Box', 'factor' => 24])->assertOk();
    }

    public function test_the_factor_must_be_more_than_one_and_the_price_not_negative(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), ['name' => 'A'])->assertJsonValidationErrors('factor');
        $this->postJson($this->url(), ['name' => 'A', 'factor' => 1])->assertJsonValidationErrors('factor');
        $this->postJson($this->url(), ['name' => 'A', 'factor' => 0])->assertJsonValidationErrors('factor');
        $this->postJson($this->url(), ['name' => 'A', 'factor' => 'ten'])->assertJsonValidationErrors('factor');
        $this->postJson($this->url(), ['name' => 'A', 'factor' => 5, 'sale_price' => -1])->assertJsonValidationErrors('sale_price');
        $this->postJson($this->url(), ['name' => '', 'factor' => 5])->assertJsonValidationErrors('name');
    }

    public function test_a_packaging_is_reached_only_through_its_own_product(): void
    {
        $box = $this->makePackaging($this->product);
        $other = $this->makeProduct($this->project, 'P2');
        $this->as(ProjectRole::Admin);

        $this->patchJson($this->url("/{$box->id}", $other), ['name' => 'X', 'factor' => 5])->assertNotFound();
        $this->deleteJson($this->url("/{$box->id}", $other))->assertNotFound();
        $this->assertDatabaseHas('packagings', ['id' => $box->id]);
    }

    public function test_the_packagings_of_another_project_cannot_be_reached(): void
    {
        $foreignProject = Project::factory()->create();
        $foreign = $this->makeProduct($foreignProject, 'F1');
        $box = $this->makePackaging($foreign);
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url('', $foreign), ['name' => 'X', 'factor' => 5])->assertNotFound();
        $this->patchJson($this->url("/{$box->id}", $foreign), ['name' => 'X', 'factor' => 5])->assertNotFound();
        $this->assertDatabaseHas('packagings', ['id' => $box->id, 'name' => 'Box']);
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('POST', "/api/projects/{project}/products/{$this->product->id}/packagings", ['name' => 'X', 'factor' => 5]);
    }

    public function test_changes_go_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), ['name' => 'Box', 'factor' => 10])->json('id');
        $this->patchJson($this->url("/{$id}"), ['name' => 'Box', 'factor' => 12]);
        $this->deleteJson($this->url("/{$id}"));

        $events = Activity::query()->where('log_name', 'packagings')->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'updated', 'deleted'], $events);
    }
}
