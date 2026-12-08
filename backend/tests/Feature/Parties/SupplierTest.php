<?php

namespace Tests\Feature\Parties;

use App\Audit\Activity;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Suppliers with cédula or RNC: validation, uniqueness, roles and isolation (ATB-4.1). */
class SupplierTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private const RNC = '131234569';

    private const CEDULA = '00100000009';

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
        return "/api/projects/{$this->project->id}/suppliers{$suffix}";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function data(array $overrides = []): array
    {
        return array_merge([
            'document_type' => 'rnc',
            'document_number' => self::RNC,
            'name' => 'Agroquímicos del Cibao SRL',
            'contact_name' => 'María Pérez',
            'phone' => '809-555-0101',
            'email' => 'ventas@cibao.example',
            'currency' => 'USD',
            'credit_days' => 30,
            'lead_time_days' => 15,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function make(array $overrides = [], ?Project $project = null): Supplier
    {
        return app(CurrentProject::class)->runAs(
            $project ?? $this->project,
            fn () => Supplier::query()->create($this->data($overrides)),
        );
    }

    public function test_an_operator_registers_a_supplier_with_an_rnc(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())
            ->assertCreated()
            ->assertJsonPath('document_type', 'rnc')
            ->assertJsonPath('document_number', self::RNC)
            ->assertJsonPath('currency', 'USD')
            ->assertJsonPath('credit_days', 30)
            ->assertJsonPath('lead_time_days', 15)
            ->assertJsonPath('active', true);
    }

    public function test_a_person_can_be_registered_with_a_cedula_typed_with_dashes(): void
    {
        $this->as(ProjectRole::Operator)
            ->postJson($this->url(), $this->data(['document_type' => 'cedula', 'document_number' => '001-0000000-9', 'lead_time_days' => null]))
            ->assertCreated()
            ->assertJsonPath('document_number', self::CEDULA)
            ->assertJsonPath('lead_time_days', null);
    }

    public function test_a_wrong_check_digit_or_the_wrong_kind_of_number_is_refused(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['document_number' => '131234560']))
            ->assertUnprocessable()->assertJsonValidationErrors('document_number');
        $this->postJson($this->url(), $this->data(['document_type' => 'cedula']))   // an RNC typed as a cédula
            ->assertUnprocessable()->assertJsonValidationErrors('document_number');
        $this->postJson($this->url(), $this->data(['document_type' => 'passport']))
            ->assertUnprocessable()->assertJsonValidationErrors('document_type');
    }

    public function test_the_document_is_unique_in_the_project_even_if_typed_differently(): void
    {
        $this->make();

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data(['document_number' => '1-31-23456-9']))
            ->assertUnprocessable()->assertJsonValidationErrors('document_number');
    }

    public function test_the_same_rnc_can_exist_in_another_project(): void
    {
        $this->make([], Project::factory()->create());

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated();
    }

    public function test_a_supplier_keeps_its_own_document_when_edited(): void
    {
        $supplier = $this->make();

        $this->as(ProjectRole::Operator)
            ->patchJson($this->url("/{$supplier->id}"), $this->data(['name' => 'New name', 'active' => false]))
            ->assertOk()->assertJsonPath('name', 'New name')->assertJsonPath('active', false);
    }

    public function test_other_fields_are_checked(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['name' => '']))->assertJsonValidationErrors('name');
        $this->postJson($this->url(), $this->data(['email' => 'not-an-email']))->assertJsonValidationErrors('email');
        $this->postJson($this->url(), $this->data(['currency' => 'EUR']))->assertJsonValidationErrors('currency');
        $this->postJson($this->url(), $this->data(['credit_days' => -1]))->assertJsonValidationErrors('credit_days');
        $this->postJson($this->url(), $this->data(['lead_time_days' => 400]))->assertJsonValidationErrors('lead_time_days');
    }

    public function test_contact_data_is_optional(): void
    {
        $this->as(ProjectRole::Operator)
            ->postJson($this->url(), ['document_type' => 'rnc', 'document_number' => self::RNC, 'name' => 'Solo nombre', 'currency' => 'DOP', 'credit_days' => 0])
            ->assertCreated()->assertJsonPath('email', null)->assertJsonPath('phone', null);
    }

    public function test_the_list_is_paged_by_name_and_searches_name_contact_and_tax_number(): void
    {
        $this->make(['name' => 'Zeta SRL', 'document_number' => '101010101', 'contact_name' => 'Luis']);
        $this->make(['name' => 'Alfa SRL']);
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('data.0.name', 'Alfa SRL')->assertJsonPath('data.1.name', 'Zeta SRL')
            ->assertJsonPath('meta.total', 2);
        $this->getJson($this->url('?q=zeta'))->assertJsonCount(1, 'data');
        $this->getJson($this->url('?q=luis'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Zeta SRL');
        $this->getJson($this->url('?q=1-01-01010-1'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Zeta SRL');
        $this->getJson($this->url('?q=%25'))->assertJsonCount(0, 'data');
    }

    public function test_the_list_filters_by_status_and_only_shows_this_project(): void
    {
        $this->make(['name' => 'Active one']);
        $this->make(['name' => 'Gone', 'document_number' => '101010101', 'active' => false]);
        $this->make(['name' => 'Foreign'], Project::factory()->create());
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url('?status=inactive'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Gone');
        $this->getJson($this->url())->assertJsonCount(2, 'data');
    }

    public function test_a_viewer_reads_but_cannot_create_or_edit_and_an_operator_cannot_delete(): void
    {
        $supplier = $this->make();

        $this->as(ProjectRole::Viewer)->getJson($this->url("/{$supplier->id}"))->assertOk();
        $this->postJson($this->url(), $this->data(['document_number' => '101010101']))->assertForbidden();
        $this->patchJson($this->url("/{$supplier->id}"), $this->data())->assertForbidden();
        $this->as(ProjectRole::Operator)->deleteJson($this->url("/{$supplier->id}"))->assertForbidden();
    }

    public function test_the_admin_deletes_a_supplier(): void
    {
        $supplier = $this->make();

        $this->as(ProjectRole::Admin)->deleteJson($this->url("/{$supplier->id}"))->assertNoContent();

        $this->assertDatabaseMissing('suppliers', ['id' => $supplier->id]);
    }

    public function test_a_supplier_of_another_project_cannot_be_reached(): void
    {
        $foreign = $this->make([], Project::factory()->create());
        $this->as(ProjectRole::Admin);

        $this->getJson($this->url("/{$foreign->id}"))->assertNotFound();
        $this->patchJson($this->url("/{$foreign->id}"), $this->data())->assertNotFound();
        $this->deleteJson($this->url("/{$foreign->id}"))->assertNotFound();
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/suppliers');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/suppliers', $this->data());
    }

    public function test_changes_go_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), $this->data())->json('id');
        $this->patchJson($this->url("/{$id}"), $this->data(['name' => 'Renamed']));

        $events = Activity::query()->where('log_name', 'suppliers')->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'updated'], $events);
    }
}
