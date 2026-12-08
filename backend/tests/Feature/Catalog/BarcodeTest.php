<?php

namespace Tests\Feature\Catalog;

use App\Audit\Activity;
use App\Models\Barcode;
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

/** Barcodes of the unit and of each packaging, and the lookup of a reading (ATB-3.7). */
class BarcodeTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private const EAN_UNIT = '4006381333931';

    private const EAN_BOX = '7461234567890';

    private Project $project;

    private Product $product;

    private Packaging $box;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        [$this->product, $this->box] = $this->makeProduct($this->project, 'P1');
    }

    /**
     * @return array{Product, Packaging}
     */
    private function makeProduct(Project $project, string $code): array
    {
        return app(CurrentProject::class)->runAs($project, function () use ($code): array {
            $category = Category::query()->firstOrCreate(['name' => 'Fungicides']);
            $unit = Unit::query()->firstOrCreate(['name' => 'Bottle'], ['symbol' => 'btl']);
            $product = Product::query()->create([
                'code' => $code, 'name' => 'Copper 100 ml', 'category_id' => $category->id, 'unit_id' => $unit->id,
                'itbis_applies' => true, 'tracks_expiry' => false, 'min_stock' => 0,
            ]);

            return [$product, $product->packagings()->create(['name' => 'Box', 'factor' => 10])];
        });
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function base(): string
    {
        return "/api/projects/{$this->project->id}";
    }

    private function url(string $suffix = '', ?Product $product = null): string
    {
        return $this->base().'/products/'.($product ?? $this->product)->id."/barcodes{$suffix}";
    }

    public function test_an_operator_assigns_a_barcode_to_the_unit_and_another_to_the_box(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), ['code' => self::EAN_UNIT])
            ->assertCreated()->assertJsonPath('code', self::EAN_UNIT)->assertJsonPath('packaging_id', null);
        $this->postJson($this->url(), ['code' => ' '.self::EAN_BOX.' ', 'packaging_id' => $this->box->id])
            ->assertCreated()->assertJsonPath('code', self::EAN_BOX)->assertJsonPath('packaging_id', $this->box->id);

        $this->getJson($this->base()."/products/{$this->product->id}")->assertOk()->assertJsonCount(2, 'barcodes');
    }

    public function test_a_product_can_have_several_barcodes_for_the_same_packaging(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), ['code' => self::EAN_UNIT])->assertCreated();
        $this->postJson($this->url(), ['code' => 'SUPPLIER-77'])->assertCreated();
    }

    public function test_a_barcode_is_unique_in_the_project_even_across_products(): void
    {
        [$other] = $this->makeProduct($this->project, 'P2');
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), ['code' => self::EAN_UNIT])->assertCreated();

        $this->postJson($this->url('', $other), ['code' => self::EAN_UNIT])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson($this->url(), ['code' => self::EAN_UNIT])->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_the_same_barcode_can_exist_in_another_project(): void
    {
        $foreign = Project::factory()->create();
        [$foreignProduct] = $this->makeProduct($foreign, 'F1');
        app(CurrentProject::class)->runAs($foreign, fn () => $foreignProduct->barcodes()->create(['code' => self::EAN_UNIT]));

        $this->as(ProjectRole::Operator)->postJson($this->url(), ['code' => self::EAN_UNIT])->assertCreated();
    }

    public function test_wrong_values_are_refused(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), [])->assertJsonValidationErrors('code');
        $this->postJson($this->url(), ['code' => '4006381333930'])->assertJsonValidationErrors('code'); // bad check digit
        $this->postJson($this->url(), ['code' => 'has space'])->assertJsonValidationErrors('code');
    }

    public function test_the_packaging_must_belong_to_this_product(): void
    {
        [, $otherBox] = $this->makeProduct($this->project, 'P2');
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), ['code' => self::EAN_UNIT, 'packaging_id' => $otherBox->id])
            ->assertUnprocessable()->assertJsonValidationErrors('packaging_id');
    }

    public function test_a_viewer_cannot_assign_or_remove_barcodes(): void
    {
        $barcode = app(CurrentProject::class)->runAs($this->project, fn () => $this->product->barcodes()->create(['code' => self::EAN_UNIT]));

        $this->as(ProjectRole::Viewer)->postJson($this->url(), ['code' => self::EAN_BOX])->assertForbidden();
        $this->deleteJson($this->url("/{$barcode->id}"))->assertForbidden();
    }

    public function test_an_operator_removes_a_barcode_and_it_can_be_used_again(): void
    {
        $barcode = app(CurrentProject::class)->runAs($this->project, fn () => $this->product->barcodes()->create(['code' => self::EAN_UNIT]));
        $this->as(ProjectRole::Operator);

        $this->deleteJson($this->url("/{$barcode->id}"))->assertNoContent();
        $this->postJson($this->url(), ['code' => self::EAN_UNIT])->assertCreated();
    }

    public function test_removing_a_packaging_removes_its_barcodes(): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->barcodes()->create(['code' => self::EAN_BOX, 'packaging_id' => $this->box->id]));
        $this->as(ProjectRole::Operator);

        $this->deleteJson($this->base()."/products/{$this->product->id}/packagings/{$this->box->id}")->assertNoContent();

        $this->assertSame(0, Barcode::withoutGlobalScopes()->count());
    }

    public function test_a_reading_identifies_the_product_and_whether_it_is_a_box_or_a_unit(): void
    {
        app(CurrentProject::class)->runAs($this->project, function (): void {
            $this->product->barcodes()->create(['code' => self::EAN_UNIT]);
            $this->product->barcodes()->create(['code' => self::EAN_BOX, 'packaging_id' => $this->box->id]);
        });
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->base().'/barcode-lookup?code='.self::EAN_UNIT)->assertOk()
            ->assertJsonPath('product.code', 'P1')->assertJsonPath('product.unit.symbol', 'btl')->assertJsonPath('packaging', null);
        $this->getJson($this->base().'/barcode-lookup?code='.self::EAN_BOX)->assertOk()
            ->assertJsonPath('packaging.name', 'Box')->assertJsonPath('packaging.factor', '10.000');
    }

    public function test_the_lookup_finds_nothing_for_unknown_codes_deleted_products_or_other_projects(): void
    {
        $foreign = Project::factory()->create();
        [$foreignProduct] = $this->makeProduct($foreign, 'F1');
        app(CurrentProject::class)->runAs($foreign, fn () => $foreignProduct->barcodes()->create(['code' => 'FOREIGN-1']));
        app(CurrentProject::class)->runAs($this->project, function (): void {
            $this->product->barcodes()->create(['code' => 'GONE-1']);
            $this->product->delete();
        });
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->base().'/barcode-lookup?code=NOPE')->assertNotFound();
        $this->getJson($this->base().'/barcode-lookup?code=FOREIGN-1')->assertNotFound();
        $this->getJson($this->base().'/barcode-lookup?code=GONE-1')->assertNotFound();
        $this->getJson($this->base().'/barcode-lookup')->assertNotFound();
    }

    public function test_a_code_with_a_slash_is_found_through_the_query(): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->barcodes()->create(['code' => 'AB/12']));

        $this->as(ProjectRole::Viewer)->getJson($this->base().'/barcode-lookup?code='.urlencode('AB/12'))->assertOk();
    }

    public function test_the_product_search_also_finds_by_barcode(): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->barcodes()->create(['code' => self::EAN_UNIT]));

        $this->as(ProjectRole::Viewer)->getJson($this->base().'/products?q='.self::EAN_UNIT)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'P1');
    }

    public function test_a_barcode_of_another_product_cannot_be_removed_through_this_one(): void
    {
        [$other] = $this->makeProduct($this->project, 'P2');
        $barcode = app(CurrentProject::class)->runAs($this->project, fn () => $other->barcodes()->create(['code' => self::EAN_UNIT]));

        $this->as(ProjectRole::Admin)->deleteJson($this->url("/{$barcode->id}"))->assertNotFound();
        $this->assertDatabaseHas('barcodes', ['id' => $barcode->id]);
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('POST', "/api/projects/{project}/products/{$this->product->id}/barcodes", ['code' => self::EAN_UNIT]);
        $this->assertProjectIsolated('GET', '/api/projects/{project}/barcode-lookup?code=X');
    }

    public function test_changes_go_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), ['code' => self::EAN_UNIT])->json('id');
        $this->deleteJson($this->url("/{$id}"));

        $events = Activity::query()->where('log_name', 'barcodes')->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'deleted'], $events);
    }
}
