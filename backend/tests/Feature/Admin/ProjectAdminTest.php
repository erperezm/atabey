<?php

namespace Tests\Feature\Admin;

use App\Models\Project;
use App\Models\User;
use App\Projects\ProjectRole;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

class ProjectAdminTest extends TestCase
{
    use RefreshesDatabase;

    private function platformAdmin(): User
    {
        return User::factory()->create(['is_platform_admin' => true]);
    }

    /** @return array<string, string> */
    private function data(string $name = 'Abonos del Cibao'): array
    {
        return [
            'name' => $name,
            'description' => 'Organic fertilizers',
            'tax_id' => '101-00000-1',
            'address' => 'Calle 1, Santiago',
            'base_currency' => 'DOP',
        ];
    }

    public function test_the_platform_admin_creates_a_project_with_its_business_data(): void
    {
        $this->actingAs($this->platformAdmin(), 'web')
            ->postJson('/api/admin/projects', $this->data())
            ->assertCreated()
            ->assertJsonPath('name', 'Abonos del Cibao')
            ->assertJsonPath('tax_id', '101000001')
            ->assertJsonPath('base_currency', 'DOP')
            ->assertJsonPath('archived', false)
            ->assertJsonPath('members_count', 0);

        $this->assertDatabaseHas('projects', ['name' => 'Abonos del Cibao', 'tax_id' => '101000001']);
    }

    public function test_base_currency_defaults_are_validated(): void
    {
        $this->actingAs($this->platformAdmin(), 'web')
            ->postJson('/api/admin/projects', [...$this->data(), 'base_currency' => 'EUR'])
            ->assertJsonValidationErrors('base_currency');
    }

    public function test_it_needs_a_name_and_a_valid_tax_id(): void
    {
        $this->actingAs($this->platformAdmin(), 'web')
            ->postJson('/api/admin/projects', ['name' => '', 'tax_id' => '12345', 'base_currency' => 'DOP'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'tax_id']);
    }

    public function test_a_tax_id_may_be_a_cedula_and_may_be_left_empty(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin, 'web')
            ->postJson('/api/admin/projects', [...$this->data('A'), 'tax_id' => '001-1234567-8'])
            ->assertCreated()->assertJsonPath('tax_id', '00112345678');
        $this->postJson('/api/admin/projects', [...$this->data('B'), 'tax_id' => null])
            ->assertCreated()->assertJsonPath('tax_id', null);
    }

    public function test_the_tax_id_error_is_in_the_users_language(): void
    {
        $this->actingAs($this->platformAdmin(), 'web')
            ->withHeader('Accept-Language', 'es')
            ->postJson('/api/admin/projects', [...$this->data(), 'tax_id' => '123'])
            ->assertJsonPath('errors.tax_id.0', 'Escribe un RNC válido (9 dígitos) o una cédula (11 dígitos).');
    }

    public function test_only_the_fields_sent_change_on_edit(): void
    {
        $project = Project::factory()->create(['name' => 'Old', 'address' => 'Somewhere']);

        $this->actingAs($this->platformAdmin(), 'web')
            ->patchJson("/api/admin/projects/{$project->id}", ['name' => 'New'])
            ->assertOk()
            ->assertJsonPath('name', 'New')
            ->assertJsonPath('address', 'Somewhere');
    }

    public function test_the_list_hides_archived_projects_unless_asked(): void
    {
        $admin = $this->platformAdmin();
        Project::factory()->create(['name' => 'Alive']);
        Project::factory()->create(['name' => 'Gone', 'archived_at' => now()]);

        $this->actingAs($admin, 'web');
        $this->getJson('/api/admin/projects?include_archived=1')->assertJsonCount(2);
    }

    public function test_archiving_and_restoring(): void
    {
        $project = Project::factory()->create();
        $this->actingAs($this->platformAdmin(), 'web');

        $this->postJson("/api/admin/projects/{$project->id}/archive")->assertOk()->assertJsonPath('archived', true);
        $this->postJson("/api/admin/projects/{$project->id}/restore")->assertOk()->assertJsonPath('archived', false);
    }

    public function test_nobody_else_manages_projects_not_even_a_project_admin(): void
    {
        $project = Project::factory()->create();
        $user = User::factory()->create();
        $project->members()->attach($user, ['role' => ProjectRole::Admin->value]);
        $this->actingAs($user, 'web');

        $this->getJson('/api/admin/projects')->assertForbidden();
        $this->postJson('/api/admin/projects', $this->data())->assertForbidden();
        $this->patchJson("/api/admin/projects/{$project->id}", ['name' => 'X'])->assertForbidden();
        $this->postJson("/api/admin/projects/{$project->id}/archive")->assertForbidden();
    }

    public function test_an_archived_project_can_be_read_but_not_changed_by_its_members(): void
    {
        $project = Project::factory()->create(['archived_at' => now()]);
        $user = User::factory()->create();
        $project->members()->attach($user, ['role' => ProjectRole::Admin->value]);
        $this->actingAs($user, 'web');

        Route::middleware(['auth:sanctum', 'project.member'])
            ->post('api/projects/{project}/probe', fn () => response()->noContent());

        $this->getJson("/api/projects/{$project->id}")->assertOk();
        $this->postJson("/api/projects/{$project->id}/probe")->assertStatus(423)
            ->assertJsonPath('message', 'This project is archived: it can be read but not changed.');
    }

    public function test_archived_projects_leave_the_selector_of_their_members(): void
    {
        $alive = Project::factory()->create(['name' => 'Alive']);
        $gone = Project::factory()->create(['name' => 'Gone', 'archived_at' => now()]);
        $user = User::factory()->create();
        $alive->members()->attach($user, ['role' => 'operator']);
        $gone->members()->attach($user, ['role' => 'operator']);

        $this->actingAs($user, 'web')->getJson('/api/user')
            ->assertJsonCount(1, 'projects')->assertJsonPath('projects.0.name', 'Alive');
    }
}
