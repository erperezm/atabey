<?php

namespace Tests\Feature\Projects;

use App\Projects\CurrentProject;
use App\Rules\ExistsInProject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\Support\Widget;
use Tests\TestCase;

/**
 * Shows the whole chain on a realistic endpoint: route -> membership middleware -> global scope
 * -> project_id stamping -> foreign key validation. Real endpoints copy this pattern.
 */
class ProjectEndpointIsolationTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:sanctum', 'project.member'])
            ->prefix('api/projects/{project}/widgets')
            ->group(function (): void {
                Route::get('/', fn () => Widget::query()->orderBy('code')->get(['id', 'project_id', 'code']));
                Route::post('/', function (Request $request) {
                    $data = $request->validate([
                        'code' => ['required', 'string', 'max:30'],
                        'name' => ['required', 'string'],
                        'parent_id' => ['nullable', new ExistsInProject('isolation_widgets')],
                    ]);

                    return response()->json(Widget::query()->create($data), 201);
                });
            });
    }

    public function test_every_endpoint_of_the_group_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/widgets');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/widgets', ['code' => 'X', 'name' => 'X']);
    }

    public function test_the_list_only_has_rows_of_the_project_in_the_url(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $user = $this->makeMember($a);
        $b->members()->attach($user, ['role' => 'viewer']);
        app(CurrentProject::class)->runAs($a, fn () => Widget::query()->create(['code' => 'A1', 'name' => 'a']));
        app(CurrentProject::class)->runAs($b, fn () => Widget::query()->create(['code' => 'B1', 'name' => 'b']));
        $this->actingAs($user);

        $this->getJson("/api/projects/{$a->id}/widgets")->assertOk()->assertJsonCount(1)->assertJsonPath('0.code', 'A1');
        $this->getJson("/api/projects/{$b->id}/widgets")->assertOk()->assertJsonCount(1)->assertJsonPath('0.code', 'B1');
    }

    public function test_creating_ignores_a_project_id_sent_by_the_client(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $this->actingAs($this->makeMember($a));

        $this->postJson("/api/projects/{$a->id}/widgets", ['code' => 'W1', 'name' => 'One', 'project_id' => $b->id])
            ->assertCreated()
            ->assertJsonPath('project_id', $a->id);
    }

    public function test_a_foreign_key_to_another_project_is_rejected(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $inB = app(CurrentProject::class)->runAs($b, fn () => Widget::query()->create(['code' => 'B1', 'name' => 'b']));
        $this->actingAs($this->makeMember($a));

        $this->postJson("/api/projects/{$a->id}/widgets", ['code' => 'W1', 'name' => 'One', 'parent_id' => $inB->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('parent_id');
    }

    public function test_a_foreign_key_inside_the_project_is_accepted(): void
    {
        $a = $this->makeProject('A');
        $parent = app(CurrentProject::class)->runAs($a, fn () => Widget::query()->create(['code' => 'P', 'name' => 'p']));
        $this->actingAs($this->makeMember($a));

        $this->postJson("/api/projects/{$a->id}/widgets", ['code' => 'W1', 'name' => 'One', 'parent_id' => $parent->id])
            ->assertCreated();
    }
}
