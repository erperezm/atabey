<?php

namespace Tests\Feature\Sales;

use App\Audit\Activity;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Packaging;
use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleLineBatch;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockLedger;
use App\Stock\StockMovement;
use App\Warehouse\DefaultLocation;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Processing a sale: prices, first-expiring-first batches, stored cost and profit (ATB-8.1, ATB-8.2). */
class SaleTest extends TestCase
{
    use AssertsProjectIsolation;
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private Location $general;

    /** Expires first, costs 10. */
    private Batch $early;

    /** Expires later, costs 12. */
    private Batch $late;

    private int $keyCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['itbis_rate' => '18', 'prices_include_itbis' => false]);
        $this->general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->update(['sale_price' => '100.0000']));
        $this->early = $this->batch($this->project, $this->product, now()->addMonths(2)->toDateString(), 'EARLY');
        $this->late = $this->batch($this->project, $this->product, now()->addMonths(8)->toDateString(), 'LATE');
        app(CurrentProject::class)->runAs($this->project, fn () => $this->late->update(['unit_cost' => '12.0000']));
        $this->stock($this->early, '5');
        $this->stock($this->late, '20');
    }

    private function stock(Batch $batch, string $quantity, ?Location $location = null): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->receive($batch, $location ?? $this->general, $quantity));
    }

    private function balance(Batch $batch, ?Location $location = null): string
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => app(StockLedger::class)->balance($batch, $location ?? $this->general));
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $path = '/sales'): string
    {
        return "/api/projects/{$this->project->id}{$path}";
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sale(array $line = [], array $overrides = []): array
    {
        return array_merge([
            'idempotency_key' => 'key-'.++$this->keyCounter.'-abcdefgh',
            'payment_type' => 'cash',
            'lines' => [array_merge(['product_id' => $this->product->id, 'quantity' => '2'], $line)],
        ], $overrides);
    }

    public function test_a_sale_is_numbered_priced_and_takes_the_stock_out(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale())
            ->assertCreated()
            ->assertJsonPath('number', 1)
            ->assertJsonPath('reference', 'INV-000001')
            ->assertJsonPath('subtotal', '200.00')
            ->assertJsonPath('itbis_total', '36.00')
            ->assertJsonPath('total', '236.00')
            ->assertJsonPath('cost_total', '20.00')
            ->assertJsonPath('profit_total', '180.00')
            ->assertJsonPath('lines.0.unit_price', '100.0000')
            ->assertJsonPath('lines.0.batches.0.quantity', '2.000');

        $this->assertSame('3.000', $this->balance($this->early));
        $movement = app(CurrentProject::class)->runAs($this->project, fn () => StockMovement::query()->where('type', 'issue')->firstOrFail());
        $this->assertSame('sale', $movement->source_type);
    }

    public function test_the_batch_that_expires_first_goes_first_and_a_line_can_take_from_several(): void
    {
        $response = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale(['quantity' => '8']))->assertCreated();

        $this->assertSame('0.000', $this->balance($this->early));
        $this->assertSame('17.000', $this->balance($this->late));
        $batches = $response->json('lines.0.batches');
        $this->assertSame([$this->early->id, $this->late->id], array_column($batches, 'batch_id'));
        $this->assertSame(['5.000', '3.000'], array_column($batches, 'quantity'));
        // 5 x 10 + 3 x 12, kept as it was that day.
        $response->assertJsonPath('lines.0.cost', '86.00')->assertJsonPath('cost_total', '86.00')->assertJsonPath('profit_total', '714.00');
    }

    public function test_goods_without_an_expiry_date_go_last(): void
    {
        $plain = $this->batch($this->project, $this->product, null, 'PLAIN');
        $this->stock($plain, '4');

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale(['quantity' => '25']))->assertCreated();

        $this->assertSame('0.000', $this->balance($this->early));
        $this->assertSame('0.000', $this->balance($this->late));
        $this->assertSame('4.000', $this->balance($plain));
    }

    public function test_an_expired_batch_is_never_taken(): void
    {
        $old = $this->batch($this->project, $this->product, now()->subDay()->toDateString(), 'OLD');
        // Stock that arrived before it expired.
        app(CurrentProject::class)->runAs($this->project, fn () => $old->forceFill(['expiry_date' => now()->addDay()->toDateString()])->save());
        $this->stock($old, '9');
        app(CurrentProject::class)->runAs($this->project, fn () => $old->forceFill(['expiry_date' => now()->subDay()->toDateString()])->save());

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale(['quantity' => '3']))->assertCreated();

        $this->assertSame('9.000', $this->balance($old));
        $this->assertSame('2.000', $this->balance($this->early));
    }

    public function test_the_seller_can_name_the_batches(): void
    {
        $line = ['quantity' => '4', 'allocations' => [['batch_id' => $this->late->id, 'location_id' => $this->general->id, 'quantity' => '4']]];

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale($line))->assertCreated()
            ->assertJsonPath('lines.0.cost', '48.00');

        $this->assertSame('5.000', $this->balance($this->early));
        $this->assertSame('16.000', $this->balance($this->late));
    }

    public function test_named_batches_must_add_up_and_have_stock_and_not_be_expired(): void
    {
        $this->as(ProjectRole::Operator);
        $short = ['quantity' => '4', 'allocations' => [['batch_id' => $this->late->id, 'location_id' => $this->general->id, 'quantity' => '3']]];
        $this->postJson($this->url(), $this->sale($short))->assertJsonValidationErrors('lines.0.allocations');

        $tooMuch = ['quantity' => '9', 'allocations' => [['batch_id' => $this->early->id, 'location_id' => $this->general->id, 'quantity' => '9']]];
        $this->postJson($this->url(), $this->sale($tooMuch))->assertJsonValidationErrors('lines.0.allocations');

        app(CurrentProject::class)->runAs($this->project, fn () => $this->early->forceFill(['expiry_date' => now()->subDay()->toDateString()])->save());
        $expired = ['quantity' => '1', 'allocations' => [['batch_id' => $this->early->id, 'location_id' => $this->general->id, 'quantity' => '1']]];
        $this->postJson($this->url(), $this->sale($expired))->assertJsonValidationErrors('lines.0.allocations');

        $this->assertSame('5.000', $this->balance($this->early));
        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => Sale::query()->count()));
    }

    public function test_without_enough_stock_nothing_is_sold_and_the_line_is_named(): void
    {
        $other = $this->product($this->project, 'FUN-002');
        app(CurrentProject::class)->runAs($this->project, fn () => $other->update(['sale_price' => '10.0000']));
        $data = $this->sale([], ['lines' => [
            ['product_id' => $this->product->id, 'quantity' => '2'],
            ['product_id' => $other->id, 'quantity' => '1'],
        ]]);

        $this->as(ProjectRole::Operator)->postJson($this->url(), $data)->assertJsonValidationErrors('lines.1.quantity');

        $this->assertSame('5.000', $this->balance($this->early));
        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => Sale::query()->count()));
        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => StockMovement::query()->where('type', 'issue')->count()));
        // The invoice number was not used up by the failed sale.
        $this->postJson($this->url(), $this->sale())->assertCreated()->assertJsonPath('number', 1);
    }

    public function test_two_lines_of_the_same_product_cannot_count_the_same_unit_twice(): void
    {
        $data = $this->sale([], ['lines' => [
            ['product_id' => $this->product->id, 'quantity' => '15'],
            ['product_id' => $this->product->id, 'quantity' => '15'],
        ]]);

        $this->as(ProjectRole::Operator)->postJson($this->url(), $data)->assertJsonValidationErrors('lines.1.quantity');
        $this->assertSame('5.000', $this->balance($this->early));
        $this->assertSame('20.000', $this->balance($this->late));
    }

    public function test_the_same_key_returns_the_same_sale_and_sells_once(): void
    {
        $data = $this->sale();
        $this->as(ProjectRole::Operator);
        $first = $this->postJson($this->url(), $data)->assertCreated();
        $second = $this->postJson($this->url(), $data)->assertOk();

        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertSame('3.000', $this->balance($this->early));
        $this->assertSame(1, app(CurrentProject::class)->runAs($this->project, fn () => Sale::query()->count()));
    }

    public function test_numbers_follow_one_another(): void
    {
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->sale())->assertJsonPath('number', 1);
        $this->postJson($this->url(), $this->sale())->assertJsonPath('number', 2);
    }

    public function test_a_package_leaves_the_stock_in_base_units_and_uses_its_own_price(): void
    {
        $box = app(CurrentProject::class)->runAs($this->project, function (): Packaging {
            $box = new Packaging(['name' => 'Box of 10', 'factor' => '10.000', 'sale_price' => '900.0000']);
            $box->product_id = $this->product->id;
            $box->save();

            return $box;
        });

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale(['packaging_id' => $box->id, 'quantity' => '1']))
            ->assertCreated()
            ->assertJsonPath('lines.0.base_quantity', '10.000')
            ->assertJsonPath('lines.0.unit_price', '900.0000')
            ->assertJsonPath('subtotal', '900.00')
            ->assertJsonPath('cost_total', '110.00');

        $this->assertSame('15.000', $this->balance($this->late));
    }

    public function test_a_package_without_a_price_of_its_own_uses_the_unit_price_times_the_factor(): void
    {
        $box = app(CurrentProject::class)->runAs($this->project, function (): Packaging {
            $box = new Packaging(['name' => 'Box of 4', 'factor' => '4.000']);
            $box->product_id = $this->product->id;
            $box->save();

            return $box;
        });

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale(['packaging_id' => $box->id, 'quantity' => '2']))
            ->assertCreated()->assertJsonPath('lines.0.unit_price', '400.0000')->assertJsonPath('subtotal', '800.00');
    }

    public function test_a_packaging_of_another_product_is_refused(): void
    {
        $other = $this->product($this->project, 'FUN-002');
        $box = app(CurrentProject::class)->runAs($this->project, function () use ($other): Packaging {
            $box = new Packaging(['name' => 'Box', 'factor' => '2.000']);
            $box->product_id = $other->id;
            $box->save();

            return $box;
        });

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale(['packaging_id' => $box->id]))
            ->assertJsonValidationErrors('lines.0.product_id');
    }

    public function test_an_operator_cannot_give_a_discount_or_change_the_price_but_an_admin_can(): void
    {
        $this->as(ProjectRole::Viewer)->postJson($this->url(), $this->sale())->assertForbidden();

        $operator = User::factory()->create();
        app(Members::class)->add($this->project, $operator, ProjectRole::Operator);
        $this->app['auth']->forgetGuards();
        $this->actingAs($operator, 'web');
        // Operators may give discounts by default (`discount.give`), so the refusal is for readers only.
        $this->postJson($this->url(), $this->sale(['discount_percent' => '10']))->assertCreated()
            ->assertJsonPath('discount_total', '20.00')->assertJsonPath('subtotal', '180.00')->assertJsonPath('total', '212.40');
        $this->postJson($this->url(), $this->sale(['unit_price' => '90']))->assertCreated()->assertJsonPath('subtotal', '180.00');
    }

    public function test_a_product_without_a_price_needs_one_typed(): void
    {
        $other = $this->product($this->project, 'FUN-002');
        $batch = $this->batch($this->project, $other, null, 'X');
        $this->stock($batch, '5');

        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->sale(['product_id' => $other->id]))->assertJsonValidationErrors('lines.0.unit_price');
        $this->postJson($this->url(), $this->sale(['product_id' => $other->id, 'unit_price' => '25']))->assertCreated()->assertJsonPath('subtotal', '50.00');
    }

    public function test_a_price_that_already_includes_itbis_is_what_the_customer_pays(): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => $this->project->forceFill(['prices_include_itbis' => true])->save());
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->update(['sale_price' => '118.0000']));

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale(['quantity' => '3']))->assertCreated()
            ->assertJsonPath('total', '354.00')->assertJsonPath('subtotal', '300.00')->assertJsonPath('itbis_total', '54.00');
    }

    public function test_a_credit_sale_needs_an_active_customer(): void
    {
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->sale([], ['payment_type' => 'credit']))->assertJsonValidationErrors('customer_id');

        $customer = app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->create(['name' => 'Ana', 'preferred_channels' => [], 'active' => false]));
        $this->postJson($this->url(), $this->sale([], ['payment_type' => 'credit', 'customer_id' => $customer->id]))->assertJsonValidationErrors('customer_id');

        app(CurrentProject::class)->runAs($this->project, fn () => $customer->update(['active' => true]));
        $this->postJson($this->url(), $this->sale([], ['payment_type' => 'credit', 'customer_id' => $customer->id]))
            ->assertCreated()->assertJsonPath('customer.name', 'Ana');
    }

    public function test_goods_leave_only_from_the_warehouse_of_the_sale(): void
    {
        $other = $this->warehouseNamed($this->project, 'Second');
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->sale([], ['warehouse_id' => $other->id]))->assertJsonValidationErrors('lines.0.quantity');

        $there = app(CurrentProject::class)->runAs($this->project, fn () => app(DefaultLocation::class)->inWarehouse($other));
        $this->stock($this->late, '6', $there);
        $this->postJson($this->url(), $this->sale(['quantity' => '6'], ['warehouse_id' => $other->id]))->assertCreated();

        $this->assertSame('0.000', $this->balance($this->late, $there));
        $this->assertSame('20.000', $this->balance($this->late));
    }

    public function test_cost_and_profit_are_shown_only_to_those_who_may_see_costs(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale())->assertCreated();
        $id = app(CurrentProject::class)->runAs($this->project, fn () => Sale::query()->firstOrFail()->id);

        $viewer = $this->as(ProjectRole::Viewer);
        $viewer->getJson($this->url())->assertOk()->assertJsonPath('data.0.total', '236.00')->assertJsonMissingPath('data.0.cost_total');
        $viewer->getJson($this->url("/sales/{$id}"))->assertOk()
            ->assertJsonMissingPath('cost_total')->assertJsonMissingPath('profit_total')
            ->assertJsonMissingPath('lines.0.cost')->assertJsonMissingPath('lines.0.batches.0.unit_cost');

        $this->as(ProjectRole::Operator)->getJson($this->url("/sales/{$id}"))->assertOk()
            ->assertJsonPath('profit_total', '180.00')->assertJsonPath('lines.0.batches.0.unit_cost', '10.0000');
    }

    public function test_the_list_filters_by_customer_and_date(): void
    {
        $customer = app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->create(['name' => 'Ana', 'preferred_channels' => []]));
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->sale([], ['customer_id' => $customer->id]))->assertCreated();
        $this->postJson($this->url(), $this->sale())->assertCreated();

        $this->getJson($this->url('/sales?customer_id='.$customer->id))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->url('/sales?from='.now()->addDay()->toDateString()))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->url('/sales'))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.number', 2);
    }

    public function test_the_request_is_checked(): void
    {
        $this->as(ProjectRole::Operator);
        $this->postJson($this->url(), $this->sale([], ['lines' => []]))->assertJsonValidationErrors('lines');
        $this->postJson($this->url(), $this->sale(['quantity' => '0']))->assertJsonValidationErrors('lines.0.quantity');
        $this->postJson($this->url(), $this->sale(['discount_percent' => '101']))->assertJsonValidationErrors('lines.0.discount_percent');
        $this->postJson($this->url(), $this->sale([], ['payment_type' => 'barter']))->assertJsonValidationErrors('payment_type');
        $this->postJson($this->url(), $this->sale([], ['sold_on' => now()->addDay()->toDateString()]))->assertJsonValidationErrors('sold_on');
        $this->postJson($this->url(), array_diff_key($this->sale(), ['idempotency_key' => 1]))->assertJsonValidationErrors('idempotency_key');
    }

    public function test_a_sale_cannot_use_things_of_another_project(): void
    {
        $other = Project::factory()->create();
        $foreign = $this->product($other, 'ZZZ-001');
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale(['product_id' => $foreign->id]))
            ->assertJsonValidationErrors('lines.0.product_id');
    }

    public function test_a_sale_is_written_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale())->assertCreated();

        $this->assertTrue(app(CurrentProject::class)->runAs($this->project, fn () => Activity::query()->where('log_name', 'sales')->exists()));
    }

    public function test_voiding_a_sale_puts_every_batch_back_and_keeps_the_invoice(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale(['quantity' => '8']))->assertCreated()->json('id');
        $this->assertSame('0.000', $this->balance($this->early));

        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Wrong customer'])
            ->assertOk()
            ->assertJsonPath('voided.reason', 'Wrong customer')
            ->assertJsonPath('voided.by', fn ($by) => $by !== null)
            ->assertJsonPath('total', '944.00');

        $this->assertSame('5.000', $this->balance($this->early));
        $this->assertSame('20.000', $this->balance($this->late));
        $types = app(CurrentProject::class)->runAs($this->project, fn () => StockMovement::query()->where('type', 'reversal')->pluck('quantity')->all());
        $this->assertEqualsCanonicalizing(['5.000', '3.000'], $types);
        $this->getJson($this->url('/sales'))->assertOk()->assertJsonPath('data.0.voided.reason', 'Wrong customer');
        // The number is not given out again.
        $this->postJson($this->url(), $this->sale())->assertCreated()->assertJsonPath('number', 2);
    }

    public function test_a_sale_is_voided_once_and_only_with_a_reason_by_someone_who_may(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale())->assertCreated()->json('id');

        $this->postJson($this->url("/sales/{$id}/void"), [])->assertJsonValidationErrors('reason');
        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'ab'])->assertJsonValidationErrors('reason');
        $this->as(ProjectRole::Viewer)->postJson($this->url("/sales/{$id}/void"), ['reason' => 'No right'])->assertForbidden();
        $this->as(ProjectRole::Operator)->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Mistake'])->assertOk();
        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Again'])->assertStatus(409);

        $this->assertSame('5.000', $this->balance($this->early));
    }

    public function test_voiding_is_written_to_the_audit_log(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale())->assertCreated()->json('id');
        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Mistake'])->assertOk();

        $entry = app(CurrentProject::class)->runAs($this->project, fn () => Activity::query()
            ->where('log_name', 'sales')->where('event', 'updated')->latest('id')->firstOrFail());
        $this->assertSame('Mistake', $entry->attribute_changes['attributes']['void_reason'] ?? null);
    }

    public function test_it_is_isolated_by_project(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/sales');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/sales', $this->sale());
        $this->assertProjectIsolated('POST', '/api/projects/{project}/sales/1/void', ['reason' => 'Mistake']);
    }

    public function test_an_admin_deletes_a_voided_sale_with_its_lines_and_the_stock_stays_balanced(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale())->assertCreated()->json('id');

        $this->as(ProjectRole::Admin)->deleteJson($this->url("/sales/{$id}"))->assertStatus(409);
        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Mistake'])->assertOk();
        $this->as(ProjectRole::Operator)->deleteJson($this->url("/sales/{$id}"))->assertForbidden();
        $this->as(ProjectRole::Admin)->deleteJson($this->url("/sales/{$id}"))->assertNoContent();

        $this->assertSame(0, app(CurrentProject::class)->runAs($this->project, fn () => Sale::query()->count() + SaleLine::query()->count() + SaleLineBatch::query()->count()));
        $this->assertSame('5.000', $this->balance($this->early));
        $this->assertTrue(app(CurrentProject::class)->runAs($this->project, fn () => Activity::query()->where('log_name', 'sales')->where('event', 'deleted')->exists()));
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function correction(array $line = [], array $overrides = []): array
    {
        $data = $this->sale($line, $overrides + ['reason' => 'Customer took more']);
        unset($data['idempotency_key']);

        return $data;
    }

    public function test_an_admin_corrects_a_sale_and_the_stock_and_money_follow(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale(['quantity' => '2']))->assertCreated()->json('id');

        // 8 units now: 5 from the early batch, 3 from the late one.
        $this->as(ProjectRole::Admin)->putJson($this->url("/sales/{$id}/correct"), $this->correction(['quantity' => '8']))
            ->assertOk()
            ->assertJsonPath('number', 1)
            ->assertJsonPath('subtotal', '800.00')
            ->assertJsonPath('total', '944.00')
            ->assertJsonPath('cost_total', '86.00')
            ->assertJsonPath('corrected.reason', 'Customer took more')
            ->assertJsonCount(2, 'lines.0.batches');

        $this->assertSame('0.000', $this->balance($this->early));
        $this->assertSame('17.000', $this->balance($this->late));
        $this->assertSame(1, app(CurrentProject::class)->runAs($this->project, fn () => Sale::query()->count()));
        // Correcting does not use another invoice number.
        $this->postJson($this->url(), $this->sale())->assertCreated()->assertJsonPath('number', 2);
    }

    public function test_a_correction_can_change_the_product_the_customer_and_the_discount(): void
    {
        $other = $this->product($this->project, 'FUN-002');
        app(CurrentProject::class)->runAs($this->project, fn () => $other->update(['sale_price' => '40.0000']));
        $this->stock($this->batch($this->project, $other, null, 'O1'), '10');
        $customer = app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->create(['name' => 'Ana', 'preferred_channels' => []]));
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale())->assertCreated()->json('id');

        $data = $this->correction(['product_id' => $other->id, 'quantity' => '3', 'discount_percent' => '10'], ['customer_id' => $customer->id]);
        $this->as(ProjectRole::Admin)->putJson($this->url("/sales/{$id}/correct"), $data)->assertOk()
            ->assertJsonPath('customer.name', 'Ana')->assertJsonPath('lines.0.product.code', 'FUN-002')
            ->assertJsonPath('subtotal', '108.00')->assertJsonPath('discount_total', '12.00');

        // What the first sale took is back, and the new product left.
        $this->assertSame('5.000', $this->balance($this->early));
        $this->assertSame(1, app(CurrentProject::class)->runAs($this->project, fn () => SaleLine::query()->count()));
    }

    public function test_a_correction_that_does_not_fit_the_stock_changes_nothing(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale(['quantity' => '2']))->assertCreated()->json('id');

        $this->as(ProjectRole::Admin)->putJson($this->url("/sales/{$id}/correct"), $this->correction(['quantity' => '99']))
            ->assertJsonValidationErrors('lines.0.quantity');

        $this->assertSame('3.000', $this->balance($this->early));
        $this->getJson($this->url("/sales/{$id}"))->assertOk()->assertJsonPath('total', '236.00')->assertJsonPath('corrected', null);
    }

    public function test_only_an_admin_corrects_and_never_a_voided_sale_and_a_reason_is_needed(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale())->assertCreated()->json('id');

        $this->putJson($this->url("/sales/{$id}/correct"), $this->correction())->assertForbidden();
        $this->as(ProjectRole::Admin)->putJson($this->url("/sales/{$id}/correct"), $this->correction([], ['reason' => '']))->assertJsonValidationErrors('reason');
        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Mistake'])->assertOk();
        $this->putJson($this->url("/sales/{$id}/correct"), $this->correction())->assertStatus(409);
    }

    public function test_a_correction_is_written_to_the_audit_log(): void
    {
        $id = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale())->assertCreated()->json('id');
        $this->as(ProjectRole::Admin)->putJson($this->url("/sales/{$id}/correct"), $this->correction(['quantity' => '4']))->assertOk();

        $entry = app(CurrentProject::class)->runAs($this->project, fn () => Activity::query()
            ->where('log_name', 'sales')->where('event', 'updated')->latest('id')->firstOrFail());
        $this->assertSame('Customer took more', $entry->attribute_changes['attributes']['correct_reason'] ?? null);
        $this->assertTrue(app(CurrentProject::class)->runAs($this->project, fn () => Activity::query()->where('log_name', 'sale_lines')->where('event', 'deleted')->exists()));
    }
}
