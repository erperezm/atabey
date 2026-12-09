<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The changes of the sale price of a product, with date and user (ATB-6.4). */
class PriceHistoryTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->ana = $this->member(ProjectRole::Admin);
        $this->actingAs($this->ana, 'web');
        // Created by Ana with a price of 100; the project's price rules do not matter here.
        $this->product = app(CurrentProject::class)->runAs($this->project, function (): Product {
            $product = $this->product($this->project);
            $product->update(['sale_price' => '100.0000']);

            return $product;
        });
    }

    private function member(ProjectRole $role): User
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $user;
    }

    private function url(): string
    {
        return "/api/projects/{$this->project->id}/products/{$this->product->id}/price-history";
    }

    private function setPrice(User $by, string $price): void
    {
        $this->actingAs($by, 'web');
        app(CurrentProject::class)->runAs($this->project, fn () => Product::query()->findOrFail($this->product->id)->update(['sale_price' => $price]));
    }

    public function test_it_lists_each_change_of_the_price_newest_first_with_who_made_it(): void
    {
        $this->setPrice($this->ana, '120.0000');
        $luis = $this->member(ProjectRole::Admin);
        $this->setPrice($luis, '120.0000'); // no change: nothing to record
        $this->setPrice($luis, '95.5000');
        $this->actingAs($this->ana, 'web');

        $rows = $this->getJson($this->url())->assertOk()->json('data');

        $this->assertSame(
            [['95.50', '120.00', $luis->name], ['120.00', '100.00', $this->ana->name]],
            array_map(fn (array $row): array => [$row['new_price'], $row['old_price'], $row['user']['name']], array_slice($rows, 0, 2)),
        );
        $this->assertSame('updated', $rows[0]['event']);
        $this->assertNotNull($rows[0]['date']);
        // Creation (no price yet), the 100 it got after, then 120 and 95.50.
        $this->assertCount(4, $rows);
        $this->assertSame(['created', null], [$rows[3]['event'], $rows[3]['new_price']]);
    }

    public function test_other_changes_of_the_product_are_not_price_changes(): void
    {
        $before = count($this->getJson($this->url())->json('data'));
        app(CurrentProject::class)->runAs($this->project, fn () => Product::query()->findOrFail($this->product->id)->update(['name' => 'Renamed']));

        $this->getJson($this->url())->assertOk()->assertJsonCount($before, 'data');
    }

    public function test_only_who_reads_the_audit_log_sees_it(): void
    {
        $this->actingAs($this->member(ProjectRole::Operator), 'web');
        $this->getJson($this->url())->assertForbidden();
    }

    public function test_another_project_cannot_read_it(): void
    {
        $this->assertProjectIsolated('GET', $this->url());
    }
}
