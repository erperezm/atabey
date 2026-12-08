<?php

namespace Tests\Feature\Parties;

use App\Audit\Activity;
use App\Models\Customer;
use App\Models\Project;
use App\Models\User;
use App\Parties\InternalCustomer;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Customers: optional tax id, phones in +1 form, delivery channels, credit, roles, isolation (ATB-4.2). */
class CustomerTest extends TestCase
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
        return "/api/projects/{$this->project->id}/customers{$suffix}";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function data(array $overrides = []): array
    {
        return array_merge([
            'document_type' => 'cedula',
            'document_number' => self::CEDULA,
            'name' => 'Juan Almonte',
            'email' => 'juan@example.com',
            'phone' => '809-555-0101',
            'whatsapp' => '829 555 0102',
            'telegram' => '@juanalmonte',
            'preferred_channels' => ['whatsapp', 'email'],
            'credit_days' => 15,
            'credit_limit' => 50000,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function make(array $overrides = [], ?Project $project = null): Customer
    {
        return app(CurrentProject::class)->runAs(
            $project ?? $this->project,
            fn () => Customer::query()->create($this->data($overrides) + ['preferred_channels' => []]),
        );
    }

    public function test_an_operator_registers_a_customer_with_everything(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())
            ->assertCreated()
            ->assertJsonPath('document_type', 'cedula')
            ->assertJsonPath('document_number', self::CEDULA)
            ->assertJsonPath('email', 'juan@example.com')
            ->assertJsonPath('phone', '+18095550101')
            ->assertJsonPath('whatsapp', '+18295550102')
            ->assertJsonPath('telegram', '@juanalmonte')
            ->assertJsonPath('preferred_channels', ['whatsapp', 'email'])
            ->assertJsonPath('credit_days', 15)
            ->assertJsonPath('credit_limit', '50000.00')
            ->assertJsonPath('active', true);
    }

    public function test_only_the_name_and_the_credit_days_are_required(): void
    {
        $this->as(ProjectRole::Operator)
            ->postJson($this->url(), ['name' => 'Cliente de mostrador', 'credit_days' => 0])
            ->assertCreated()
            ->assertJsonPath('document_type', null)
            ->assertJsonPath('document_number', null)
            ->assertJsonPath('phone', null)
            ->assertJsonPath('preferred_channels', [])
            ->assertJsonPath('credit_limit', null);
    }

    public function test_blank_optional_fields_are_saved_as_none(): void
    {
        $this->as(ProjectRole::Operator)
            ->postJson($this->url(), $this->data(['document_type' => '', 'document_number' => ' ', 'email' => '', 'phone' => '', 'whatsapp' => ' ', 'telegram' => '', 'credit_limit' => null]))
            ->assertCreated()
            ->assertJsonPath('document_number', null)
            ->assertJsonPath('email', null)
            ->assertJsonPath('whatsapp', null)
            ->assertJsonPath('telegram', null);
    }

    public function test_customers_without_a_document_can_be_many(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), ['name' => 'Uno', 'credit_days' => 0])->assertCreated();
        $this->postJson($this->url(), ['name' => 'Dos', 'credit_days' => 0])->assertCreated();
    }

    public function test_the_document_needs_its_kind_and_the_kind_its_number(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['document_type' => null]))->assertJsonValidationErrors('document_type');
        $this->postJson($this->url(), $this->data(['document_number' => null]))->assertJsonValidationErrors('document_number');
    }

    public function test_a_wrong_check_digit_or_the_wrong_kind_is_refused(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['document_number' => '00100000008']))->assertJsonValidationErrors('document_number');
        $this->postJson($this->url(), $this->data(['document_type' => 'rnc']))->assertJsonValidationErrors('document_number');
        $this->postJson($this->url(), $this->data(['document_type' => 'rnc', 'document_number' => self::RNC]))->assertCreated();
    }

    public function test_the_document_is_unique_in_the_project_but_not_across_projects(): void
    {
        $this->make();
        $this->make([], Project::factory()->create());
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['document_number' => '001-0000000-9']))
            ->assertUnprocessable()->assertJsonValidationErrors('document_number');
    }

    public function test_a_customer_keeps_its_own_document_when_edited(): void
    {
        $customer = $this->make();

        $this->as(ProjectRole::Operator)
            ->patchJson($this->url("/{$customer->id}"), $this->data(['name' => 'Juan A.', 'active' => false]))
            ->assertOk()->assertJsonPath('name', 'Juan A.')->assertJsonPath('active', false);
    }

    public function test_phones_must_be_dominican_or_international_with_a_plus(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['phone' => '305-555-0100']))->assertJsonValidationErrors('phone');
        $this->postJson($this->url(), $this->data(['whatsapp' => '12345']))->assertJsonValidationErrors('whatsapp');
        $this->postJson($this->url(), $this->data(['document_number' => self::RNC, 'document_type' => 'rnc', 'whatsapp' => '+34 612 345 678']))
            ->assertCreated()->assertJsonPath('whatsapp', '+34612345678');
    }

    public function test_channels_are_known_and_not_repeated(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['preferred_channels' => ['sms']]))->assertJsonValidationErrors('preferred_channels.0');
        $this->postJson($this->url(), $this->data(['preferred_channels' => 'email']))->assertJsonValidationErrors('preferred_channels');
        $this->postJson($this->url(), $this->data(['preferred_channels' => ['email', 'email', 'telegram']]))
            ->assertCreated()->assertJsonPath('preferred_channels', ['email', 'telegram']);
    }

    public function test_credit_is_checked(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['credit_days' => 400]))->assertJsonValidationErrors('credit_days');
        $this->postJson($this->url(), $this->data(['credit_days' => null]))->assertJsonValidationErrors('credit_days');
        $this->postJson($this->url(), $this->data(['credit_limit' => -1]))->assertJsonValidationErrors('credit_limit');
        $this->postJson($this->url(), $this->data(['credit_limit' => 10.123]))->assertJsonValidationErrors('credit_limit');
        $this->postJson($this->url(), $this->data(['email' => 'nope']))->assertJsonValidationErrors('email');
        $this->postJson($this->url(), $this->data(['name' => '']))->assertJsonValidationErrors('name');
    }

    public function test_editing_can_clear_the_channels_and_the_limit(): void
    {
        $customer = $this->make();

        $this->as(ProjectRole::Operator)
            ->patchJson($this->url("/{$customer->id}"), $this->data(['preferred_channels' => [], 'credit_limit' => null]))
            ->assertOk()->assertJsonPath('preferred_channels', [])->assertJsonPath('credit_limit', null);
    }

    public function test_the_list_is_paged_by_name_and_searches_name_email_document_and_phones(): void
    {
        $this->make(['name' => 'Zeta', 'document_number' => '101010101', 'document_type' => 'rnc', 'email' => 'zeta@corp.example', 'phone' => '+18495550199', 'whatsapp' => null]);
        $this->make(['name' => 'Alfa']);
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('data.0.name', 'Alfa')->assertJsonPath('data.1.name', 'Internal use')
            ->assertJsonPath('data.2.name', 'Zeta')->assertJsonPath('meta.total', 3);
        $this->getJson($this->url('?q=zet'))->assertJsonCount(1, 'data');
        $this->getJson($this->url('?q=corp.example'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Zeta');
        $this->getJson($this->url('?q=1-01-01010-1'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Zeta');
        $this->getJson($this->url('?q=849-555-0199'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Zeta');
        $this->getJson($this->url('?q=%25'))->assertJsonCount(0, 'data');
    }

    public function test_the_list_filters_by_status_and_only_shows_this_project(): void
    {
        $this->make(['name' => 'Active one']);
        $this->make(['name' => 'Gone', 'document_number' => '101010101', 'document_type' => 'rnc', 'active' => false]);
        $this->make(['name' => 'Foreign'], Project::factory()->create());
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url('?status=inactive'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Gone');
        // The two of this project plus the one every project has for internal use.
        $this->getJson($this->url())->assertJsonCount(3, 'data');
    }

    public function test_a_viewer_reads_but_cannot_change_and_an_operator_cannot_delete(): void
    {
        $customer = $this->make();

        $this->as(ProjectRole::Viewer)->getJson($this->url("/{$customer->id}"))->assertOk();
        $this->postJson($this->url(), $this->data(['document_number' => self::RNC, 'document_type' => 'rnc']))->assertForbidden();
        $this->patchJson($this->url("/{$customer->id}"), $this->data())->assertForbidden();
        $this->as(ProjectRole::Operator)->deleteJson($this->url("/{$customer->id}"))->assertForbidden();
    }

    public function test_the_admin_deletes_a_customer(): void
    {
        $customer = $this->make();

        $this->as(ProjectRole::Admin)->deleteJson($this->url("/{$customer->id}"))->assertNoContent();

        $this->assertDatabaseMissing('customers', ['id' => $customer->id]);
    }

    public function test_a_customer_of_another_project_cannot_be_reached(): void
    {
        $foreign = $this->make([], Project::factory()->create());
        $this->as(ProjectRole::Admin);

        $this->getJson($this->url("/{$foreign->id}"))->assertNotFound();
        $this->patchJson($this->url("/{$foreign->id}"), $this->data())->assertNotFound();
        $this->deleteJson($this->url("/{$foreign->id}"))->assertNotFound();
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/customers');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/customers', $this->data());
    }

    public function test_changes_go_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), $this->data())->json('id');
        $this->patchJson($this->url("/{$id}"), $this->data(['name' => 'Renamed']));

        $events = Activity::query()->where('log_name', 'customers')->where('subject_id', $id)->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'updated'], $events);
    }

    public function test_every_project_has_an_internal_use_customer_from_the_start(): void
    {
        $internal = app(CurrentProject::class)->runAs(
            $this->project,
            fn () => Customer::query()->where('is_internal', true)->get(),
        );

        $this->assertCount(1, $internal);
        $this->assertSame('Internal use', $internal[0]->name);
        $this->assertNull($internal[0]->document_number);
        $this->assertSame([], $internal[0]->preferred_channels);
    }

    public function test_the_internal_customer_is_created_once_and_in_the_language_of_the_creator(): void
    {
        $service = app(InternalCustomer::class);
        $first = $service->ensureFor($this->project);

        $this->assertTrue($service->ensureFor($this->project)->is($first));

        app()->setLocale('es');
        $other = Project::factory()->create();
        $this->assertSame('Uso interno', $service->ensureFor($other)->name);
    }

    public function test_the_internal_customer_is_listed_marked_and_cannot_be_deleted_or_deactivated(): void
    {
        $this->as(ProjectRole::Admin);
        $internal = $this->getJson($this->url('?q=internal'))->assertJsonCount(1, 'data')->json('data.0');

        $this->assertTrue($internal['is_internal']);
        $this->deleteJson($this->url("/{$internal['id']}"))->assertStatus(409)
            ->assertJsonPath('message', 'This is the project\'s own customer for internal use. It cannot be deleted or deactivated.');
        $this->patchJson($this->url("/{$internal['id']}"), ['name' => 'Consumo propio', 'credit_days' => 0, 'active' => false])
            ->assertOk()->assertJsonPath('name', 'Consumo propio')->assertJsonPath('active', true);
        $this->assertDatabaseHas('customers', ['id' => $internal['id']]);
    }

    public function test_regular_customers_are_not_internal_and_reports_can_leave_the_internal_one_out(): void
    {
        $this->make(['name' => 'Real']);
        $names = app(CurrentProject::class)->runAs(
            $this->project,
            fn () => Customer::query()->external()->pluck('name')->all(),
        );

        $this->assertSame(['Real'], $names);
        $this->as(ProjectRole::Viewer)->getJson($this->url('?q=real'))->assertJsonPath('data.0.is_internal', false);
    }
}
