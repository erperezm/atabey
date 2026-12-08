<?php

namespace Tests\Feature\Stock;

use App\Audit\Activity;
use App\Models\Batch;
use App\Models\Location;
use App\Models\Project;
use App\Models\Shrinkage;
use App\Models\ShrinkageReason;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Shrinkage\DefaultShrinkageReasons;
use App\Stock\StockLedger;
use App\Stock\StockMovement;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Writing off goods as shrinkage with a reason from the project's list (ATB-7.4). */
class ShrinkageTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Batch $batch;

    private Location $general;

    private ShrinkageReason $expired;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->general = $this->generalLocation($this->project);
        $this->batch = $this->batch($this->project, $this->product($this->project), '2027-06-01');
        app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->receive($this->batch, $this->general, '50'));
        $this->expired = app(CurrentProject::class)->runAs($this->project, fn () => ShrinkageReason::query()->where('name', 'Expired')->firstOrFail());
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $path = '/stock/shrinkages'): string
    {
        return "/api/projects/{$this->project->id}{$path}";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function data(array $overrides = []): array
    {
        return array_merge([
            'batch_id' => $this->batch->id, 'location_id' => $this->general->id,
            'shrinkage_reason_id' => $this->expired->id, 'quantity' => '3.5', 'note' => 'Past date',
        ], $overrides);
    }

    public function test_a_project_starts_with_the_usual_reasons_only_when_it_has_none(): void
    {
        $names = $this->as(ProjectRole::Viewer)->getJson($this->url('/shrinkage-reasons'))->assertOk()->json('*.name');
        $this->assertSame(['Damaged', 'Expired', 'Lost', 'Other', 'Spilled'], $names);

        app(DefaultShrinkageReasons::class)->ensureFor($this->project);
        $this->assertSame(5, app(CurrentProject::class)->runAs($this->project, fn () => ShrinkageReason::query()->count()));
    }

    public function test_an_operator_writes_off_goods_and_the_stock_and_cost_follow(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())
            ->assertCreated()
            ->assertJsonPath('quantity', '3.500')
            ->assertJsonPath('reason.name', 'Expired')
            ->assertJsonPath('unit_cost', '10.0000')
            ->assertJsonPath('total_cost', '35.00');

        $this->assertSame('46.500', app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->balance($this->batch, $this->general)));
        $movement = app(CurrentProject::class)->runAs($this->project, fn () => StockMovement::query()->where('type', 'shrinkage')->firstOrFail());
        $this->assertSame('-3.500', $movement->quantity);
        $this->assertSame('shrinkage', $movement->source_type);
    }

    public function test_the_cost_is_kept_as_it_was_when_the_batch_cost_changes_later(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data(['quantity' => '2']))->assertCreated();
        app(CurrentProject::class)->runAs($this->project, fn () => $this->batch->update(['unit_cost' => '99.0000']));

        $row = $this->getJson($this->url())->assertOk()->json('data.0');
        $this->assertSame('20.00', $row['total_cost']);
    }

    public function test_the_reason_and_the_quantity_are_required_and_must_fit_the_stock(): void
    {
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->data(['shrinkage_reason_id' => null]))->assertJsonValidationErrors('shrinkage_reason_id');
        $this->postJson($this->url(), $this->data(['quantity' => '0']))->assertJsonValidationErrors('quantity');
        $this->postJson($this->url(), $this->data(['quantity' => '51']))->assertJsonValidationErrors('quantity');

        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => Shrinkage::query()->count()));
        $this->assertSame('50.000', app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->balance($this->batch, $this->general)));
    }

    public function test_a_viewer_reads_but_cannot_write_off_and_does_not_see_costs(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated();

        $this->as(ProjectRole::Viewer);
        $this->postJson($this->url(), $this->data())->assertForbidden();
        $row = $this->getJson($this->url())->assertOk()->json('data.0');
        $this->assertArrayNotHasKey('total_cost', $row);
        $this->assertArrayNotHasKey('unit_cost', $row);
    }

    public function test_the_list_can_be_filtered_by_reason(): void
    {
        $damaged = app(CurrentProject::class)->runAs($this->project, fn () => ShrinkageReason::query()->where('name', 'Damaged')->firstOrFail());
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->data())->assertCreated();
        $this->postJson($this->url(), $this->data(['shrinkage_reason_id' => $damaged->id, 'quantity' => '1']))->assertCreated();

        $this->getJson($this->url().'?reason_id='.$damaged->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.reason.name', 'Damaged');
    }

    public function test_reasons_are_added_renamed_and_deleted_by_the_right_roles(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url('/shrinkage-reasons'), ['name' => ' Rain '])->assertCreated()->assertJsonPath('name', 'Rain')->json('id');
        $this->postJson($this->url('/shrinkage-reasons'), ['name' => 'Rain'])->assertJsonValidationErrors('name');
        $this->patchJson($this->url("/shrinkage-reasons/{$id}"), ['name' => 'Flood'])->assertOk()->assertJsonPath('name', 'Flood');
        $this->deleteJson($this->url("/shrinkage-reasons/{$id}"))->assertForbidden();

        $this->as(ProjectRole::Admin)->deleteJson($this->url("/shrinkage-reasons/{$id}"))->assertNoContent();
    }

    public function test_a_reason_with_records_is_kept(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated();

        $this->as(ProjectRole::Admin)->deleteJson($this->url("/shrinkage-reasons/{$this->expired->id}"))->assertStatus(409);
    }

    public function test_it_is_recorded_in_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated();

        $this->assertSame(1, Activity::query()->where('log_name', 'shrinkages')->where('event', 'created')->count());
    }

    public function test_nothing_leaks_between_projects(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/stock/shrinkages');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/stock/shrinkages', $this->data());
        $this->assertProjectIsolated('GET', '/api/projects/{project}/shrinkage-reasons');
    }

    public function test_a_batch_or_reason_of_another_project_is_rejected(): void
    {
        $other = Project::factory()->create();
        $foreignBatch = $this->batch($other, $this->product($other, 'OTH-1'));
        $foreignReason = app(CurrentProject::class)->runAs($other, fn () => ShrinkageReason::query()->firstOrFail());

        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->data(['batch_id' => $foreignBatch->id]))->assertJsonValidationErrors('batch_id');
        $this->postJson($this->url(), $this->data(['shrinkage_reason_id' => $foreignReason->id]))->assertJsonValidationErrors('shrinkage_reason_id');
    }

    public function test_voiding_a_write_off_puts_the_goods_back_once(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated()->json('id');
        $this->assertSame('46.500', app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->balance($this->batch, $this->general)));

        $this->postJson($this->url("/stock/shrinkages/{$id}/void"), [])->assertJsonValidationErrors('reason');
        $this->postJson($this->url("/stock/shrinkages/{$id}/void"), ['reason' => 'Counted wrong'])
            ->assertOk()->assertJsonPath('voided.reason', 'Counted wrong');
        $this->postJson($this->url("/stock/shrinkages/{$id}/void"), ['reason' => 'Again'])->assertStatus(409);

        $this->assertSame('50.000', app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->balance($this->batch, $this->general)));
        $this->as(ProjectRole::Viewer)->postJson($this->url("/stock/shrinkages/{$id}/void"), ['reason' => 'No right'])->assertForbidden();
    }

    public function test_an_admin_deletes_only_a_voided_write_off(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated()->json('id');

        $this->as(ProjectRole::Admin)->deleteJson($this->url("/stock/shrinkages/{$id}"))->assertStatus(409);
        $this->postJson($this->url("/stock/shrinkages/{$id}/void"), ['reason' => 'Mistake'])->assertOk();
        $this->as(ProjectRole::Operator)->deleteJson($this->url("/stock/shrinkages/{$id}"))->assertForbidden();
        $this->as(ProjectRole::Admin)->deleteJson($this->url("/stock/shrinkages/{$id}"))->assertNoContent();

        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => Shrinkage::query()->count()));
        $this->assertSame('50.000', app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->balance($this->batch, $this->general)));
    }
}
