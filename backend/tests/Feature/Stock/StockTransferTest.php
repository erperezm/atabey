<?php

namespace Tests\Feature\Stock;

use App\Audit\Activity;
use App\Models\Batch;
use App\Models\Location;
use App\Models\Project;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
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

    /** @return array{Location, int} A place in a second warehouse, and the id of that warehouse. */
    private function annex(): array
    {
        $annex = $this->warehouseNamed($this->project, 'Annex');
        $place = app(CurrentProject::class)->runAs($this->project, fn () => Location::query()->where('warehouse_id', $annex->id)->firstOrFail());

        return [$place, $annex->id];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function shipment(int $warehouseId, array $overrides = []): array
    {
        return array_merge([
            'batch_id' => $this->batch->id, 'from_location_id' => $this->general->id,
            'to_warehouse_id' => $warehouseId, 'quantity' => '20', 'note' => 'To the annex',
        ], $overrides);
    }

    private function shipUrl(): string
    {
        return "/api/projects/{$this->project->id}/stock/shipments";
    }

    public function test_goods_leave_the_origin_at_once_and_wait_in_transit(): void
    {
        [, $annexId] = $this->annex();

        $response = $this->as(ProjectRole::Operator)->postJson($this->shipUrl(), $this->shipment($annexId))->assertCreated();

        $response->assertJsonPath('status', 'in_transit')->assertJsonPath('to', null)->assertJsonPath('to_warehouse.name', 'Annex')
            ->assertJsonPath('quantity', '20.000')->assertJsonPath('received_at', null);
        $this->assertSame('30.000', $this->balance($this->general));
        // Not in any location, but the summary says how much is on its way.
        $this->getJson("/api/projects/{$this->project->id}/stock")->assertJsonPath('data.0.in_transit', '20.000')->assertJsonPath('data.0.quantity', '30.000');
    }

    public function test_the_destination_receives_them_into_its_general_location_or_a_chosen_one(): void
    {
        [$annexGeneral, $annexId] = $this->annex();
        $shelf = app(CurrentProject::class)->runAs($this->project, fn () => Location::query()->create(['warehouse_id' => $annexId, 'name' => 'Shelf']));
        $this->as(ProjectRole::Operator);
        $first = $this->postJson($this->shipUrl(), $this->shipment($annexId))->json('id');
        $second = $this->postJson($this->shipUrl(), $this->shipment($annexId, ['quantity' => '5']))->json('id');

        $this->postJson("{$this->url()}/{$first}/receive")->assertOk()->assertJsonPath('status', 'received')
            ->assertJsonPath('to.name', 'General')->assertJsonPath('to.warehouse', 'Annex')->assertJsonPath('received_by.id', auth()->id());
        $this->postJson("{$this->url()}/{$second}/receive", ['location_id' => $shelf->id])->assertOk()->assertJsonPath('to.name', 'Shelf');

        $this->assertSame('20.000', $this->balance($annexGeneral));
        $this->assertSame('5.000', $this->balance($shelf));
        $this->assertSame('25.000', $this->balance($this->general));
        // The whole is still there: 25 here, 25 there.
        $this->assertSame('0', (string) StockTransfer::query()->where('status', 'in_transit')->count());
    }

    public function test_goods_are_received_once_only_and_into_the_right_warehouse(): void
    {
        [, $annexId] = $this->annex();
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->shipUrl(), $this->shipment($annexId))->json('id');

        // A place of the origin warehouse is not where they were sent.
        $this->postJson("{$this->url()}/{$id}/receive", ['location_id' => $this->aisle->id])->assertUnprocessable()->assertJsonValidationErrors('location_id');
        $this->assertSame('in_transit', StockTransfer::query()->find($id)->status->value);

        $this->postJson("{$this->url()}/{$id}/receive")->assertOk();
        $this->postJson("{$this->url()}/{$id}/receive")->assertStatus(409);
        $this->assertSame(1, StockMovement::query()->where('type', 'transfer_in')->where('source_id', $id)->count());
    }

    public function test_goods_in_transit_can_be_called_back(): void
    {
        [$annexGeneral, $annexId] = $this->annex();
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->shipUrl(), $this->shipment($annexId))->json('id');

        $this->postJson("{$this->url()}/{$id}/cancel", ['location_id' => $this->aisle->id])->assertOk()
            ->assertJsonPath('status', 'cancelled')->assertJsonPath('to', null);

        $this->assertSame('30.000', $this->balance($this->general));
        $this->assertSame('20.000', $this->balance($this->aisle));
        $this->assertSame('0.000', $this->balance($annexGeneral));
        $this->postJson("{$this->url()}/{$id}/receive")->assertStatus(409);
    }

    public function test_a_shipment_is_checked(): void
    {
        [, $annexId] = $this->annex();
        $this->as(ProjectRole::Operator);
        $home = $this->general->warehouse_id;

        $this->postJson($this->shipUrl(), $this->shipment($home))->assertJsonValidationErrors('to_warehouse_id');
        $this->postJson($this->shipUrl(), $this->shipment($annexId, ['quantity' => '51']))->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($this->shipUrl(), [])->assertJsonValidationErrors(['batch_id', 'from_location_id', 'to_warehouse_id', 'quantity']);
        app(CurrentProject::class)->runAs($this->project, fn () => Warehouse::query()->whereKey($annexId)->update(['active' => false]));
        $this->postJson($this->shipUrl(), $this->shipment($annexId))->assertJsonValidationErrors('to_warehouse_id');
        $this->assertSame(0, StockTransfer::query()->count());
        $this->assertSame('50.000', $this->balance($this->general));
    }

    public function test_a_warehouse_with_goods_on_the_way_cannot_be_switched_off_or_deleted(): void
    {
        [, $annexId] = $this->annex();
        $this->as(ProjectRole::Operator)->postJson($this->shipUrl(), $this->shipment($annexId))->assertCreated();
        $base = "/api/projects/{$this->project->id}/warehouses/{$annexId}";

        $this->as(ProjectRole::Admin);
        $this->patchJson($base, ['name' => 'Annex', 'active' => false])->assertStatus(409);
        $this->deleteJson($base)->assertStatus(409);
    }

    public function test_the_history_can_show_only_what_is_in_transit(): void
    {
        [, $annexId] = $this->annex();
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->data(['quantity' => '1']))->assertCreated();
        $this->postJson($this->shipUrl(), $this->shipment($annexId))->assertCreated();

        $this->getJson($this->url())->assertJsonPath('meta.total', 2);
        $this->getJson($this->url().'?status=in_transit')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.status', 'in_transit');
    }

    public function test_viewers_cannot_ship_receive_or_cancel_and_outsiders_cannot_reach_them(): void
    {
        [, $annexId] = $this->annex();
        $id = $this->as(ProjectRole::Operator)->postJson($this->shipUrl(), $this->shipment($annexId))->json('id');

        $this->as(ProjectRole::Viewer);
        $this->postJson($this->shipUrl(), $this->shipment($annexId))->assertForbidden();
        $this->postJson("{$this->url()}/{$id}/receive")->assertForbidden();
        $this->postJson("{$this->url()}/{$id}/cancel")->assertForbidden();

        $this->assertProjectIsolated('POST', '/api/projects/{project}/stock/shipments', $this->shipment($annexId));
        $this->assertProjectIsolated('POST', "/api/projects/{project}/stock/transfers/{$id}/receive");
    }

    public function test_a_move_goes_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated();

        $this->assertSame(1, Activity::query()->where('log_name', 'stock_transfers')->where('event', 'created')->count());
    }

    public function test_voiding_a_transfer_puts_the_goods_back_where_they_were(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated()->json('id');

        $this->postJson($this->url()."/{$id}/void", [])->assertJsonValidationErrors('reason');
        $this->postJson($this->url()."/{$id}/void", ['reason' => 'Wrong aisle'])
            ->assertOk()->assertJsonPath('status', 'voided')->assertJsonPath('voided.reason', 'Wrong aisle');

        $this->assertSame('50.000', $this->balance($this->general));
        $this->assertSame('0.000', $this->balance($this->aisle));
        $this->postJson($this->url()."/{$id}/void", ['reason' => 'Again'])->assertStatus(409);
    }

    public function test_a_transfer_cannot_be_voided_when_the_goods_moved_on(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated()->json('id');
        app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->issue($this->batch, $this->aisle, '5'));

        $this->postJson($this->url()."/{$id}/void", ['reason' => 'Mistake'])->assertStatus(409);

        $this->assertSame('30.000', $this->balance($this->general));
        $this->assertSame('15.000', $this->balance($this->aisle));
        $this->assertSame('completed', StockTransfer::query()->findOrFail($id)->status->value);
    }

    public function test_goods_in_transit_are_called_back_not_voided(): void
    {
        $annex = $this->warehouseNamed($this->project, 'Annex');
        $this->as(ProjectRole::Operator);
        $id = $this->postJson("/api/projects/{$this->project->id}/stock/shipments", [
            'batch_id' => $this->batch->id, 'from_location_id' => $this->general->id, 'to_warehouse_id' => $annex->id, 'quantity' => '10',
        ])->assertCreated()->json('id');

        $this->postJson($this->url()."/{$id}/void", ['reason' => 'Mistake'])->assertStatus(409);
    }

    public function test_a_viewer_cannot_void_a_transfer(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->json('id');
        $this->as(ProjectRole::Viewer)->postJson($this->url()."/{$id}/void", ['reason' => 'No right'])->assertForbidden();
    }

    public function test_an_admin_deletes_only_a_voided_transfer(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data())->assertCreated()->json('id');

        $this->as(ProjectRole::Admin)->deleteJson($this->url()."/{$id}")->assertStatus(409);
        $this->postJson($this->url()."/{$id}/void", ['reason' => 'Mistake'])->assertOk();
        $this->as(ProjectRole::Operator)->deleteJson($this->url()."/{$id}")->assertForbidden();
        $this->as(ProjectRole::Admin)->deleteJson($this->url()."/{$id}")->assertNoContent();

        $this->assertSame(0, StockTransfer::query()->count());
        $this->assertSame('50.000', $this->balance($this->general));
    }
}
