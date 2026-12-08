<?php

namespace Tests\Feature\Stock;

use App\Audit\Activity;
use App\Models\Batch;
use App\Models\Location;
use App\Models\Project;
use App\Models\StockTransfer;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockBalance;
use App\Stock\StockLedger;
use App\Stock\StockMovement;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Moving a batch between locations of one warehouse (ATB-7.3). */
class StockTransferTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Batch $batch;

    private Location $general;

    private Location $aisle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->general = $this->generalLocation($this->project);
        $this->aisle = app(CurrentProject::class)->runAs($this->project, fn () => Location::query()->create([
            'warehouse_id' => $this->general->warehouse_id, 'name' => 'Aisle 1',
        ]));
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

    private function url(): string
    {
        return "/api/projects/{$this->project->id}/stock/transfers";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function data(array $overrides = []): array
    {
        return array_merge([
            'batch_id' => $this->batch->id, 'from_location_id' => $this->general->id,
            'to_location_id' => $this->aisle->id, 'quantity' => '20', 'note' => 'Tidy up',
        ], $overrides);
    }

    private function balance(Location $location): string
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->balance($this->batch, $location));
    }

    public function test_an_operator_moves_part_of_a_batch_and_the_total_stays(): void
    {
        $response = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated();

        $response->assertJsonPath('quantity', '20.000')->assertJsonPath('from.name', 'General')->assertJsonPath('to.name', 'Aisle 1')
            ->assertJsonPath('batch.batch_number', 'L1')->assertJsonPath('note', 'Tidy up')->assertJsonPath('created_by.id', auth()->id());
        $this->assertSame('30.000', $this->balance($this->general));
        $this->assertSame('20.000', $this->balance($this->aisle));
        // The cost of the batch does not move with it.
        $this->assertSame('10.0000', $this->batch->fresh()->unit_cost);
    }

    public function test_both_movements_point_back_to_the_transfer(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data(['note' => null]))->assertCreated();

        $transfer = StockTransfer::query()->firstOrFail();
        $movements = StockMovement::query()->where('source_type', $transfer->getMorphClass())->where('source_id', $transfer->id)->orderBy('id')->get();
        $this->assertSame(['transfer_out', 'transfer_in'], $movements->map(fn ($m) => $m->type->value)->all());
        $this->assertSame(['-20.000', '20.000'], $movements->pluck('quantity')->all());
    }

    public function test_the_whole_quantity_can_be_moved_but_not_more(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['quantity' => '50.001']))->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->assertSame('50.000', $this->balance($this->general));
        $this->assertSame(0, StockTransfer::query()->count());

        $this->postJson($this->url(), $this->data(['quantity' => '50']))->assertCreated();
        $this->assertSame('0.000', $this->balance($this->general));
    }

    public function test_the_two_places_must_differ_and_share_a_warehouse(): void
    {
        $this->as(ProjectRole::Operator);
        $annex = $this->warehouseNamed($this->project, 'Annex');
        $other = app(CurrentProject::class)->runAs($this->project, fn () => Location::query()->where('warehouse_id', $annex->id)->firstOrFail());

        $this->postJson($this->url(), $this->data(['to_location_id' => $this->general->id]))->assertJsonValidationErrors('to_location_id');
        $this->postJson($this->url(), $this->data(['to_location_id' => $other->id]))->assertJsonValidationErrors('to_location_id');
        $this->assertSame(0, StockTransfer::query()->count());
    }

    public function test_a_switched_off_destination_refuses_and_leaves_nothing_moved(): void
    {
        $this->as(ProjectRole::Operator);
        app(CurrentProject::class)->runAs($this->project, fn () => $this->aisle->update(['active' => false]));

        $this->postJson($this->url(), $this->data())->assertUnprocessable()->assertJsonValidationErrors('to_location_id');
        $this->assertSame('50.000', $this->balance($this->general));
        $this->assertSame(0, StockTransfer::query()->count());
        $this->assertSame(0, StockBalance::query()->where('location_id', $this->aisle->id)->where('quantity', '>', 0)->count());
    }

    public function test_the_fields_are_validated(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), [])->assertJsonValidationErrors(['batch_id', 'from_location_id', 'to_location_id', 'quantity']);
        $this->postJson($this->url(), $this->data(['quantity' => '0']))->assertJsonValidationErrors('quantity');
        $this->postJson($this->url(), $this->data(['quantity' => '1.0005']))->assertJsonValidationErrors('quantity');
        $this->postJson($this->url(), $this->data(['batch_id' => 99999]))->assertJsonValidationErrors('batch_id');
    }

    public function test_the_history_lists_newest_first(): void
    {
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->data(['quantity' => '5', 'note' => 'first']))->assertCreated();
        $this->postJson($this->url(), $this->data(['quantity' => '7', 'note' => 'second']))->assertCreated();

        $this->getJson($this->url())->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.note', 'second')->assertJsonPath('data.1.note', 'first');
    }

    public function test_a_viewer_reads_but_does_not_move(): void
    {
        $this->as(ProjectRole::Viewer);

        $this->getJson($this->url())->assertOk();
        $this->postJson($this->url(), $this->data())->assertForbidden();
    }

    public function test_a_batch_of_another_project_cannot_be_moved(): void
    {
        $other = Project::factory()->create();
        $foreign = $this->batch($other, $this->product($other));
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['batch_id' => $foreign->id]))->assertJsonValidationErrors('batch_id');
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/stock/transfers');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/stock/transfers', $this->data());
    }

    public function test_a_move_goes_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated();

        $this->assertSame(1, Activity::query()->where('log_name', 'stock_transfers')->where('event', 'created')->count());
    }
}
