<?php

namespace Tests\Feature\Stock;

use App\Audit\Activity;
use App\Models\Batch;
use App\Models\Location;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockLedger;
use App\Stock\StockMovement;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** A physical count of a warehouse and the adjustment of its differences (ATB-7.6). */
class StockCountTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Batch $batch;

    private Location $general;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->general = $this->generalLocation($this->project);
        $this->batch = $this->batch($this->project, $this->product($this->project), '2027-06-01');
        app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->receive($this->batch, $this->general, '50'));
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $path = '/stock/counts'): string
    {
        return "/api/projects/{$this->project->id}{$path}";
    }

    private function balance(): string
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->balance($this->batch, $this->general));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function data(string $counted = '47', array $overrides = []): array
    {
        return array_merge([
            'warehouse_id' => $this->general->warehouse_id, 'reason' => 'Year-end count',
            'lines' => [['batch_id' => $this->batch->id, 'location_id' => $this->general->id, 'counted' => $counted]],
        ], $overrides);
    }

    public function test_the_sheet_shows_what_the_system_holds_in_the_warehouse(): void
    {
        $this->as(ProjectRole::Admin)->getJson($this->url('/stock/counts/sheet?warehouse_id='.$this->general->warehouse_id))
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.system', '50.000')->assertJsonPath('data.0.batch.batch_number', 'L1')
            ->assertJsonPath('data.0.location.name', $this->general->name);
    }

    public function test_less_than_the_system_takes_stock_out_and_records_the_cost_of_the_loss(): void
    {
        $this->as(ProjectRole::Admin)->postJson($this->url(), $this->data('47'))
            ->assertCreated()
            ->assertJsonPath('reason', 'Year-end count')
            ->assertJsonPath('lines.0.system', '50.000')->assertJsonPath('lines.0.counted', '47.000')
            ->assertJsonPath('lines.0.difference', '-3.000')->assertJsonPath('lines.0.difference_cost', '-30.00');

        $this->assertSame('47.000', $this->balance());
        $movement = app(CurrentProject::class)->runAs($this->project, fn () => StockMovement::query()->where('type', 'adjustment')->firstOrFail());
        $this->assertSame('-3.000', $movement->quantity);
        $this->assertSame('Year-end count', $movement->note);
    }

    public function test_more_than_the_system_adds_stock(): void
    {
        $this->as(ProjectRole::Admin)->postJson($this->url(), $this->data('52.5'))->assertCreated()->assertJsonPath('lines.0.difference', '2.500');

        $this->assertSame('52.500', $this->balance());
    }

    public function test_a_line_that_matches_is_recorded_without_a_movement(): void
    {
        $this->as(ProjectRole::Admin)->postJson($this->url(), $this->data('50'))->assertCreated()->assertJsonPath('lines.0.difference', '0.000');

        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => StockMovement::query()->where('type', 'adjustment')->count()));
    }

    public function test_the_reason_is_required_and_a_failure_changes_nothing(): void
    {
        $this->as(ProjectRole::Admin);
        $this->postJson($this->url(), $this->data('47', ['reason' => '  ']))->assertJsonValidationErrors('reason');
        $this->postJson($this->url(), $this->data('-1'))->assertJsonValidationErrors('lines.0.counted');

        $this->assertSame('50.000', $this->balance());
    }

    public function test_a_place_of_another_warehouse_or_a_repeated_line_is_refused(): void
    {
        $annex = $this->warehouseNamed($this->project, 'Annex');
        $this->as(ProjectRole::Admin);
        $this->postJson($this->url(), $this->data('47', ['warehouse_id' => $annex->id]))->assertJsonValidationErrors('lines.0.location_id');

        $twice = $this->data('47');
        $twice['lines'][] = $twice['lines'][0];
        $this->postJson($this->url(), $twice)->assertJsonValidationErrors('lines.1.batch_id');
        $this->assertSame('50.000', $this->balance());
    }

    public function test_only_the_admin_counts(): void
    {
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->data())->assertForbidden();
        $this->getJson($this->url())->assertForbidden();
        $this->getJson($this->url('/stock/counts/sheet?warehouse_id='.$this->general->warehouse_id))->assertForbidden();
        $this->assertSame('50.000', $this->balance());
    }

    public function test_the_history_lists_the_counts_and_the_audit_log_records_them(): void
    {
        $this->as(ProjectRole::Admin)->postJson($this->url(), $this->data())->assertCreated();

        $this->getJson($this->url())->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.lines.0.difference', '-3.000');
        $this->assertSame(1, Activity::query()->where('log_name', 'stock_counts')->where('event', 'created')->count());
    }

    public function test_nothing_leaks_between_projects(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/stock/counts');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/stock/counts', $this->data());
    }
}
