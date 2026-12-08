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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Product photos: resized with GD, kept in the core and served with cache headers (ATB-3.5). */
class ProductPhotoTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->project = Project::factory()->create();
        $this->product = $this->makeProduct($this->project);
    }

    private function makeProduct(Project $project): Product
    {
        return app(CurrentProject::class)->runAs($project, function (): Product {
            $category = Category::query()->create(['name' => 'Seeds']);
            $unit = Unit::query()->create(['name' => 'Bag', 'symbol' => 'bag']);

            return Product::query()->create([
                'code' => 'P1', 'name' => 'Corn', 'category_id' => $category->id, 'unit_id' => $unit->id,
                'itbis_applies' => true, 'tracks_expiry' => false, 'min_stock' => 0,
            ]);
        });
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(?Product $product = null): string
    {
        return "/api/projects/{$this->project->id}/products/".($product ?? $this->product)->id.'/photo';
    }

    public function test_an_operator_uploads_a_photo_that_is_scaled_to_400_pixels(): void
    {
        $response = $this->as(ProjectRole::Operator)
            ->post($this->url(), ['photo' => UploadedFile::fake()->image('corn.png', 1000, 500)], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertNotNull($response->json('photo'));

        $stored = $this->getJson($this->url())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        [$width, $height] = getimagesizefromstring((string) $stored->getContent());
        $this->assertSame([400, 200], [$width, $height]);
        $this->assertStringContainsString('max-age=31536000', (string) $stored->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $stored->headers->get('Cache-Control'));
    }

    public function test_a_small_picture_is_never_enlarged(): void
    {
        $this->as(ProjectRole::Operator)
            ->post($this->url(), ['photo' => UploadedFile::fake()->image('small.jpg', 120, 80)], ['Accept' => 'application/json'])
            ->assertOk();

        [$width, $height] = getimagesizefromstring((string) $this->getJson($this->url())->getContent());
        $this->assertSame([120, 80], [$width, $height]);
    }

    public function test_a_new_photo_replaces_the_old_file_and_changes_the_version(): void
    {
        $this->as(ProjectRole::Operator);
        $first = $this->post($this->url(), ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->json('photo');
        $oldPath = $this->product->fresh()->photo_path;

        $second = $this->post($this->url(), ['photo' => UploadedFile::fake()->image('b.jpg')], ['Accept' => 'application/json'])->json('photo');

        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing((string) $oldPath);
        Storage::disk('local')->assertExists((string) $this->product->fresh()->photo_path);
    }

    public function test_removing_the_photo_deletes_the_file(): void
    {
        $this->as(ProjectRole::Operator);
        $this->post($this->url(), ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertOk();
        $path = (string) $this->product->fresh()->photo_path;

        $this->deleteJson($this->url())->assertNoContent();

        Storage::disk('local')->assertMissing($path);
        $this->getJson($this->url())->assertNotFound();
        $this->getJson("/api/projects/{$this->project->id}/products/{$this->product->id}")->assertJsonPath('photo', null);
    }

    public function test_without_a_photo_the_answer_is_not_found(): void
    {
        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertNotFound();
    }

    public function test_a_viewer_can_see_the_photo_but_not_change_it(): void
    {
        $this->as(ProjectRole::Operator)
            ->post($this->url(), ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertOk();

        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk();
        $this->post($this->url(), ['photo' => UploadedFile::fake()->image('b.jpg')], ['Accept' => 'application/json'])->assertForbidden();
        $this->deleteJson($this->url())->assertForbidden();
    }

    public function test_only_pictures_of_a_sensible_size_are_accepted(): void
    {
        $this->as(ProjectRole::Operator);
        $headers = ['Accept' => 'application/json'];

        $this->post($this->url(), ['photo' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain')], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->post($this->url(), ['photo' => UploadedFile::fake()->createWithContent('fake.png', 'this is not a picture')], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->post($this->url(), ['photo' => UploadedFile::fake()->image('big.jpg')->size(6000)], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->post($this->url(), [], $headers)->assertUnprocessable()->assertJsonValidationErrors('photo');
    }

    public function test_the_photo_of_a_product_of_another_project_cannot_be_reached(): void
    {
        $foreign = $this->makeProduct(Project::factory()->create());

        $this->as(ProjectRole::Admin)->getJson($this->url($foreign))->assertNotFound();
        $this->post($this->url($foreign), ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertNotFound();
        $this->deleteJson($this->url($foreign))->assertNotFound();
    }

    public function test_outsiders_and_anonymous_callers_are_refused(): void
    {
        $outsider = User::factory()->create();
        $this->actingAs($outsider, 'web')->getJson($this->url())->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson($this->url())->assertUnauthorized();
    }
}
