<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Searching, filtering, sorting and paging the product list (ATB-3.4). */
class ProductSearchTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    private Category $fungicides;

    private Category $seeds;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, ProjectRole::Viewer);
        $this->actingAs($user, 'web');

        app(CurrentProject::class)->runAs($this->project, function (): void {
            $this->fungicides = Category::query()->create(['name' => 'Fungicides']);
            $this->seeds = Category::query()->create(['name' => 'Seeds']);
            $this->unit = Unit::query()->create(['name' => 'Bag', 'symbol' => 'bag']);
        });
    }

    private function make(string $code, string $name, Category $category, bool $active = true): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => Product::query()->create([
            'code' => $code, 'name' => $name, 'category_id' => $category->id, 'unit_id' => $this->unit->id,
            'itbis_applies' => true, 'tracks_expiry' => false, 'min_stock' => 0, 'active' => $active,
        ]));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function codes(array $query = []): array
    {
        $response = $this->getJson("/api/projects/{$this->project->id}/products?".http_build_query($query))->assertOk();

        /** @var list<array{code: string}> $rows */
        $rows = $response->json('data');

        return array_values(array_column($rows, 'code'));
    }

    private function stock(): void
    {
        $this->make('FUN-1', 'Copper fungicide', $this->fungicides);
        $this->make('SEE-1', 'Corn seed', $this->seeds);
        $this->make('SEE-2', 'Bean seed', $this->seeds, active: false);
    }

    public function test_it_searches_the_code_and_the_name_ignoring_case(): void
    {
        $this->stock();

        $this->assertSame(['SEE-1', 'SEE-2'], $this->codes(['q' => 'see']));
        $this->assertSame(['FUN-1'], $this->codes(['q' => 'COPPER']));
        $this->assertSame([], $this->codes(['q' => 'nothing']));
    }

    public function test_wildcards_typed_by_the_user_are_plain_characters(): void
    {
        $this->stock();

        $this->assertSame([], $this->codes(['q' => '%']));
        $this->assertSame([], $this->codes(['q' => 'S_E']));
    }

    public function test_it_filters_by_category_and_by_status(): void
    {
        $this->stock();

        $this->assertSame(['SEE-1', 'SEE-2'], $this->codes(['category_id' => $this->seeds->id]));
        $this->assertSame(['FUN-1', 'SEE-1'], $this->codes(['status' => 'active']));
        $this->assertSame(['SEE-2'], $this->codes(['status' => 'inactive']));
        $this->assertSame(['SEE-1'], $this->codes(['category_id' => $this->seeds->id, 'status' => 'active']));
    }

    public function test_it_sorts_by_code_name_or_category_in_either_direction(): void
    {
        $this->stock();

        $this->assertSame(['SEE-2', 'SEE-1', 'FUN-1'], $this->codes(['sort' => 'code', 'direction' => 'desc']));
        $this->assertSame(['SEE-2', 'FUN-1', 'SEE-1'], $this->codes(['sort' => 'name']));
        $this->assertSame(['FUN-1', 'SEE-1', 'SEE-2'], $this->codes(['sort' => 'category']));
        $this->assertSame(['SEE-1', 'SEE-2', 'FUN-1'], $this->codes(['sort' => 'category', 'direction' => 'desc']));
    }

    public function test_it_pages_the_list_and_reports_the_totals(): void
    {
        $this->stock();
        $url = "/api/projects/{$this->project->id}/products";

        $this->getJson("{$url}?per_page=2")->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta', ['current_page' => 1, 'last_page' => 2, 'per_page' => 2, 'total' => 3]);
        $this->getJson("{$url}?per_page=2&page=2")->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'SEE-2');
    }

    public function test_it_refuses_an_unknown_sort_or_a_page_size_out_of_range(): void
    {
        $url = "/api/projects/{$this->project->id}/products";

        $this->getJson("{$url}?sort=cost")->assertUnprocessable()->assertJsonValidationErrors('sort');
        $this->getJson("{$url}?per_page=500")->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->getJson("{$url}?status=gone")->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_the_search_never_shows_products_of_another_project(): void
    {
        $this->stock();
        $other = Project::factory()->create();
        app(CurrentProject::class)->runAs($other, function (): void {
            $category = Category::query()->create(['name' => 'Fungicides']);
            $unit = Unit::query()->create(['name' => 'Bag', 'symbol' => 'bag']);
            Product::query()->create([
                'code' => 'FUN-9', 'name' => 'Other', 'category_id' => $category->id, 'unit_id' => $unit->id,
                'itbis_applies' => true, 'tracks_expiry' => false, 'min_stock' => 0,
            ]);
        });

        $this->assertSame(['FUN-1'], $this->codes(['q' => 'FUN']));
    }
}
