<?php

namespace Tests\Feature\Purchasing;

use App\Audit\Activity;
use App\Models\Batch;
use App\Models\Category;
use App\Models\ExpenseCategory;
use App\Models\Location;
use App\Models\Packaging;
use App\Models\Product;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\PurchaseExpense;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Money\DailyRates;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Purchasing\PurchaseStatus;
use App\Stock\StockLedger;
use App\Warehouse\DefaultLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Purchases as drafts: header, several lines, rates, rules per line, roles, isolation (ATB-5.1). */
class PurchaseTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    private Supplier $supplier;

    private Product $product;

    private Packaging $box;

    private Location $location;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->project = Project::factory()->create();
        [$this->supplier, $this->product, $this->box] = $this->catalogOf($this->project);
        $this->location = app(DefaultLocation::class)->ensureFor($this->project);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array{Supplier, Product, Packaging}
     */
    private function catalogOf(Project $project, string $code = 'FUN-001'): array
    {
        return app(CurrentProject::class)->runAs($project, function () use ($code): array {
            $category = Category::query()->firstOrCreate(['name' => 'Fungicides']);
            $unit = Unit::query()->firstOrCreate(['name' => 'Bottle'], ['symbol' => 'btl']);
            $product = Product::query()->create([
                'code' => $code, 'name' => "Product {$code}", 'category_id' => $category->id, 'unit_id' => $unit->id,
                'itbis_applies' => true, 'tracks_expiry' => true, 'min_stock' => '0', 'active' => true,
            ]);

            return [
                Supplier::query()->firstOrCreate(['document_number' => '131234569'], [
                    'document_type' => 'rnc', 'name' => 'Agro Import SRL', 'currency' => 'DOP', 'credit_days' => 30,
                ]),
                $product,
                $product->packagings()->create(['name' => 'Box of 10', 'factor' => '10']),
            ];
        });
    }

    private function as(ProjectRole $role): static
    {
        $this->user = User::factory()->create();
        app(Members::class)->add($this->project, $this->user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->user, 'web');
    }

    private function url(string $suffix = ''): string
    {
        return "/api/projects/{$this->project->id}/purchases{$suffix}";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function line(array $overrides = []): array
    {
        return array_merge([
            'product_id' => $this->product->id, 'packaging_id' => $this->box->id, 'quantity' => '20',
            'unit_cost' => '150.5000', 'batch_number' => 'L-2026-1', 'expiry_date' => '2027-12-01',
            'location_id' => $this->location->id,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function data(array $overrides = []): array
    {
        return array_merge([
            'purchase_date' => '2026-12-05', 'supplier_id' => $this->supplier->id, 'supplier_invoice' => 'A-1001',
            'kind' => 'container', 'payment_terms' => 'cash', 'origin' => 'Miami', 'currency' => 'DOP',
            'lines' => [$this->line()],
        ], $overrides);
    }

    private function setRate(string $rate = '58.500000'): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => app(DailyRates::class)->set('2026-12-08', $rate, null));
    }

    /** @param array<string, mixed> $overrides */
    private function draft(array $overrides = []): int
    {
        return $this->postJson($this->url(), $this->data($overrides))->assertCreated()->json('id');
    }

    public function test_an_operator_saves_a_draft_with_its_lines_and_totals(): void
    {
        $response = $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data([
            'supplier_invoice' => '  A-1001 ',
            'lines' => [$this->line(), $this->line(['packaging_id' => null, 'quantity' => '3', 'unit_cost' => '12.3456', 'batch_number' => '', 'expiry_date' => '2028-01-01'])],
        ]))->assertCreated();

        $response->assertJsonPath('status', 'draft')->assertJsonPath('number', null)
            ->assertJsonPath('supplier_invoice', 'A-1001')->assertJsonPath('kind', 'container')
            ->assertJsonPath('origin', 'Miami')->assertJsonPath('currency', 'DOP')->assertJsonPath('exchange_rate', '1.000000')
            ->assertJsonPath('editable', true)->assertJsonPath('created_by.id', $this->user->id)
            ->assertJsonCount(2, 'lines')
            ->assertJsonPath('lines.0.packaging.name', 'Box of 10')->assertJsonPath('lines.0.quantity', '20.000')
            ->assertJsonPath('lines.0.line_total', '3010.00')
            ->assertJsonPath('lines.1.packaging', null)->assertJsonPath('lines.1.batch_number', null)
            ->assertJsonPath('lines.1.line_total', '37.04') // 3 x 12.3456, rounded half-up
            ->assertJsonPath('lines.0.warehouse.name', 'Main warehouse')->assertJsonPath('lines.0.location.name', 'General')
            ->assertJsonPath('total', '3047.04')->assertJsonPath('total_dop', '3047.04');
        $this->assertSame([1, 2], Purchase::query()->first()->lines->pluck('position')->all());
    }

    public function test_a_draft_does_not_take_a_number_nor_touch_inventory(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();

        $this->assertNull(Purchase::query()->find($id)->number);
        $this->assertSame(PurchaseStatus::Draft, Purchase::query()->find($id)->status);
    }

    public function test_a_dollar_purchase_takes_the_rate_of_the_day_and_is_blocked_without_it(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['currency' => 'USD']))->assertUnprocessable()->assertJsonValidationErrors('exchange_rate');

        $this->setRate();
        $this->postJson($this->url(), $this->data(['currency' => 'USD', 'lines' => [$this->line(['unit_cost' => '10', 'quantity' => '2'])]]))
            ->assertCreated()->assertJsonPath('exchange_rate', '58.500000')
            ->assertJsonPath('total', '20.00')->assertJsonPath('total_dop', '1170.00');
    }

    public function test_amounts_are_shown_in_both_currencies(): void
    {
        $this->setRate('58.500000');
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['currency' => 'USD', 'lines' => [$this->line(['quantity' => '3', 'unit_cost' => '12.3456'])]]))
            ->assertCreated()->assertJsonPath('lines.0.line_total', '37.04')->assertJsonPath('lines.0.line_total_dop', '2166.84')
            ->assertJsonPath('total_dop', '2166.84')->assertJsonPath('rate_overridden', false);
    }

    public function test_an_admin_can_set_the_rate_of_one_purchase_and_it_stays_when_others_edit_it(): void
    {
        $this->setRate('58.500000');
        $this->as(ProjectRole::Admin);
        $id = $this->draft(['currency' => 'USD', 'exchange_rate' => '60.25', 'lines' => [$this->line(['quantity' => '2', 'unit_cost' => '10'])]]);

        $this->getJson($this->url("/{$id}"))->assertJsonPath('exchange_rate', '60.250000')->assertJsonPath('rate_overridden', true)
            ->assertJsonPath('total_dop', '1205.00');

        // Another admin edits without a rate: the document keeps the one it was given.
        $this->as(ProjectRole::Admin)->putJson($this->url("/{$id}"), $this->data(['currency' => 'USD', 'origin' => 'Haina']))
            ->assertOk()->assertJsonPath('exchange_rate', '60.250000')->assertJsonPath('rate_overridden', true);

        // Typing another rate replaces it; switching to pesos or to no override goes back to normal.
        $this->putJson($this->url("/{$id}"), $this->data(['currency' => 'USD', 'exchange_rate' => '61']))->assertJsonPath('exchange_rate', '61.000000');
        $this->putJson($this->url("/{$id}"), $this->data(['currency' => 'DOP']))->assertJsonPath('exchange_rate', '1.000000')->assertJsonPath('rate_overridden', false);
        $this->putJson($this->url("/{$id}"), $this->data(['currency' => 'USD']))->assertJsonPath('exchange_rate', '58.500000')->assertJsonPath('rate_overridden', false);
    }

    public function test_the_rate_override_is_validated_and_only_for_admins(): void
    {
        $this->setRate();
        $this->as(ProjectRole::Admin);
        $this->postJson($this->url(), $this->data(['currency' => 'USD', 'exchange_rate' => '0']))->assertJsonValidationErrors('exchange_rate');
        $this->postJson($this->url(), $this->data(['currency' => 'USD', 'exchange_rate' => '1.0000001']))->assertJsonValidationErrors('exchange_rate');

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->data(['currency' => 'USD', 'exchange_rate' => '60']))
            ->assertUnprocessable()->assertJsonValidationErrors('exchange_rate');
    }

    public function test_an_admin_rate_on_a_peso_purchase_is_ignored(): void
    {
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url(), $this->data(['currency' => 'DOP', 'exchange_rate' => '60']))
            ->assertCreated()->assertJsonPath('exchange_rate', '1.000000')->assertJsonPath('rate_overridden', false);
    }

    public function test_a_credit_purchase_falls_due_after_the_suppliers_credit_days(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['payment_terms' => 'credit']))
            ->assertCreated()->assertJsonPath('due_date', '2027-01-04'); // 2026-12-05 + 30 days
        $this->postJson($this->url(), $this->data())->assertJsonPath('due_date', null);
    }

    public function test_the_header_is_validated(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), [])->assertJsonValidationErrors(['purchase_date', 'supplier_id', 'kind', 'payment_terms', 'currency', 'lines']);
        $this->postJson($this->url(), $this->data(['purchase_date' => '2026-12-09']))->assertJsonValidationErrors('purchase_date');
        $this->postJson($this->url(), $this->data(['kind' => 'pallet']))->assertJsonValidationErrors('kind');
        $this->postJson($this->url(), $this->data(['lines' => []]))->assertJsonValidationErrors('lines');
    }

    public function test_every_line_is_validated(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['lines' => [$this->line(['quantity' => '-1', 'unit_cost' => '-1'])]]))
            ->assertJsonValidationErrors(['lines.0.quantity', 'lines.0.unit_cost']);
        $this->postJson($this->url(), $this->data(['lines' => [$this->line(['quantity' => '1.0005'])]]))
            ->assertJsonValidationErrors('lines.0.quantity');
        // A draft may lack the date while goods are still being received; confirming asks for it.
        $this->setRate();
        $id = $this->postJson($this->url(), $this->data(['lines' => [$this->line(['expiry_date' => null])]]))->assertCreated()->json('id');
        $this->postJson($this->url("/{$id}/confirm"))->assertUnprocessable();
        $this->assertSame(0, Batch::query()->count());
        $this->postJson($this->url(), $this->data(['lines' => [$this->line(), $this->line(['expiry_date' => 'soon'])]]))
            ->assertJsonValidationErrors('lines.1.expiry_date');
    }

    public function test_a_product_without_expiry_needs_no_date(): void
    {
        $plain = app(CurrentProject::class)->runAs($this->project, fn () => tap($this->product->replicate(['code']), function (Product $p): void {
            $p->forceFill(['code' => 'SOA-001', 'tracks_expiry' => false])->save();
        }));
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['lines' => [$this->line(['product_id' => $plain->id, 'packaging_id' => null, 'expiry_date' => null])]]))
            ->assertCreated();
    }

    public function test_a_packaging_must_belong_to_the_lines_product(): void
    {
        [, $other, $otherBox] = $this->catalogOf($this->project, 'FUN-002');
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['lines' => [$this->line(['product_id' => $other->id, 'packaging_id' => $this->box->id])]]))
            ->assertJsonValidationErrors('lines.0.packaging_id');
        $this->postJson($this->url(), $this->data(['lines' => [$this->line(['product_id' => $other->id, 'packaging_id' => $otherBox->id])]]))
            ->assertCreated();
    }

    public function test_switched_off_products_and_places_are_refused(): void
    {
        $this->as(ProjectRole::Operator);
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->forceFill(['active' => false])->save());
        $this->postJson($this->url(), $this->data())->assertJsonValidationErrors('lines.0.product_id');
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->forceFill(['active' => true])->save());

        $annex = app(CurrentProject::class)->runAs($this->project, fn () => Warehouse::query()->create(['name' => 'Annex']));
        $annexLocation = app(CurrentProject::class)->runAs($this->project, fn () => $annex->locations()->firstOrFail());
        $this->postJson($this->url(), $this->data(['lines' => [$this->line(['location_id' => $annexLocation->id])]]))->assertCreated()
            ->assertJsonPath('lines.0.warehouse.name', 'Annex');

        app(CurrentProject::class)->runAs($this->project, fn () => $annex->forceFill(['active' => false])->save());
        $this->postJson($this->url(), $this->data(['lines' => [$this->line(['location_id' => $annexLocation->id])]]))
            ->assertJsonValidationErrors('lines.0.location_id');
    }

    public function test_things_of_another_project_cannot_be_used(): void
    {
        $other = Project::factory()->create();
        [$foreignSupplier, $foreignProduct] = $this->catalogOf($other);
        $foreignLocation = app(DefaultLocation::class)->ensureFor($other);
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['supplier_id' => $foreignSupplier->id]))->assertJsonValidationErrors('supplier_id');
        $this->postJson($this->url(), $this->data(['lines' => [$this->line(['product_id' => $foreignProduct->id, 'packaging_id' => null])]]))
            ->assertJsonValidationErrors('lines.0.product_id');
        $this->postJson($this->url(), $this->data(['lines' => [$this->line(['location_id' => $foreignLocation->id])]]))
            ->assertJsonValidationErrors('lines.0.location_id');
    }

    public function test_updating_keeps_lines_with_an_id_changes_them_and_drops_the_rest(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft(['lines' => [$this->line(), $this->line(['quantity' => '5']), $this->line(['quantity' => '7'])]]);
        $lines = $this->getJson($this->url("/{$id}"))->json('lines');

        $this->putJson($this->url("/{$id}"), $this->data([
            'supplier_invoice' => 'B-2',
            'lines' => [
                $this->line(['quantity' => '9']),                                // new line, typed first
                ['id' => $lines[2]['id']] + $this->line(['quantity' => '8']),    // kept and changed
            ],
        ]))->assertOk()
            ->assertJsonPath('supplier_invoice', 'B-2')->assertJsonCount(2, 'lines')
            ->assertJsonPath('lines.0.quantity', '9.000')
            ->assertJsonPath('lines.1.id', $lines[2]['id'])->assertJsonPath('lines.1.quantity', '8.000');
        $this->assertDatabaseMissing('purchase_lines', ['id' => $lines[0]['id']]);
        $this->assertDatabaseMissing('purchase_lines', ['id' => $lines[1]['id']]);
    }

    public function test_a_line_of_another_purchase_cannot_be_taken(): void
    {
        $this->as(ProjectRole::Operator);
        $first = $this->draft();
        $second = $this->draft();
        $foreign = $this->getJson($this->url("/{$first}"))->json('lines.0.id');

        $this->putJson($this->url("/{$second}"), $this->data(['lines' => [['id' => $foreign] + $this->line()]]))
            ->assertJsonValidationErrors('lines.0.id');
    }

    public function test_only_the_creator_or_an_admin_edits_and_only_a_draft(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();

        $this->as(ProjectRole::Operator)->putJson($this->url("/{$id}"), $this->data())->assertForbidden();
        $this->as(ProjectRole::Admin)->putJson($this->url("/{$id}"), $this->data(['origin' => 'Santo Domingo']))
            ->assertOk()->assertJsonPath('origin', 'Santo Domingo');

        Purchase::query()->whereKey($id)->update(['status' => 'confirmed']);
        $this->putJson($this->url("/{$id}"), $this->data())->assertStatus(409)
            ->assertJsonPath('message', 'Only a draft purchase can be changed or deleted.');
        $this->deleteJson($this->url("/{$id}"))->assertStatus(409);
    }

    public function test_the_admin_deletes_a_draft_with_its_lines(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();
        $this->deleteJson($this->url("/{$id}"))->assertForbidden();

        $this->as(ProjectRole::Admin)->deleteJson($this->url("/{$id}"))->assertNoContent();
        $this->assertDatabaseMissing('purchases', ['id' => $id]);
        $this->assertDatabaseCount('purchase_lines', 0);
    }

    public function test_the_list_searches_filters_and_pages(): void
    {
        $this->as(ProjectRole::Operator);
        $this->draft(['supplier_invoice' => 'A-1001', 'purchase_date' => '2026-12-01']);
        $this->draft(['supplier_invoice' => 'B-2002', 'purchase_date' => '2026-12-06']);
        Purchase::query()->where('supplier_invoice', 'B-2002')->update(['status' => 'confirmed']);

        $this->getJson($this->url())->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.supplier_invoice', 'B-2002')->assertJsonPath('data.0.line_count', 1)
            ->assertJsonMissingPath('data.0.lines');
        $this->getJson($this->url('?q=A-10'))->assertJsonPath('meta.total', 1);
        $this->getJson($this->url('?q=Agro'))->assertJsonPath('meta.total', 2);
        $this->getJson($this->url('?status=confirmed'))->assertJsonPath('meta.total', 1);
        $this->getJson($this->url('?from=2026-12-05'))->assertJsonPath('meta.total', 1);
        $this->getJson($this->url('?to=2026-12-02'))->assertJsonPath('meta.total', 1);
        $this->getJson($this->url('?per_page=1'))->assertJsonPath('meta.last_page', 2);
    }

    public function test_a_viewer_reads_but_does_not_write(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();

        $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk();
        $this->getJson($this->url("/{$id}"))->assertOk()->assertJsonPath('editable', false);
        $this->postJson($this->url(), $this->data())->assertForbidden();
        $this->putJson($this->url("/{$id}"), $this->data())->assertForbidden();
    }

    public function test_a_purchase_of_another_project_cannot_be_reached(): void
    {
        $other = Project::factory()->create();
        $foreign = app(CurrentProject::class)->runAs($other, fn () => Purchase::query()->create([
            'purchase_date' => '2026-12-01', 'supplier_id' => $this->catalogOf($other)[0]->id, 'kind' => 'batch',
            'payment_terms' => 'cash', 'currency' => 'DOP', 'exchange_rate' => '1',
        ]));
        $this->as(ProjectRole::Admin);

        $this->getJson($this->url("/{$foreign->id}"))->assertNotFound();
        $this->putJson($this->url("/{$foreign->id}"), $this->data())->assertNotFound();
        $this->deleteJson($this->url("/{$foreign->id}"))->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function cost(array $overrides = []): array
    {
        $category = app(CurrentProject::class)->runAs($this->project, fn () => ExpenseCategory::query()->firstOrCreate(['name' => 'Freight']));

        return array_merge([
            'expense_category_id' => $category->id, 'description' => 'Sea freight', 'currency' => 'DOP', 'amount' => '12500.00',
        ], $overrides);
    }

    public function test_a_purchase_carries_expenses_in_their_own_currency(): void
    {
        $this->setRate('58.500000');
        $this->as(ProjectRole::Operator);

        $response = $this->postJson($this->url(), $this->data(['currency' => 'USD', 'expenses' => [
            $this->cost(['description' => '  Sea freight ']),
            $this->cost(['description' => 'Customs', 'currency' => 'USD', 'amount' => '100', 'supplier_id' => $this->supplier->id]),
        ]]))->assertCreated();

        $response->assertJsonCount(2, 'expenses')
            ->assertJsonPath('expenses.0.description', 'Sea freight')->assertJsonPath('expenses.0.category.name', 'Freight')
            ->assertJsonPath('expenses.0.exchange_rate', '1.000000')->assertJsonPath('expenses.0.amount_dop', '12500.00')
            ->assertJsonPath('expenses.1.exchange_rate', '58.500000')->assertJsonPath('expenses.1.amount_dop', '5850.00')
            ->assertJsonPath('expenses.1.supplier.name', 'Agro Import SRL')
            ->assertJsonPath('expenses_total_dop', '18350.00');
    }

    public function test_expenses_are_replaced_on_edit_and_keep_their_rate(): void
    {
        $this->setRate('58.500000');
        $this->as(ProjectRole::Operator);
        $id = $this->draft(['expenses' => [$this->cost(['currency' => 'USD', 'amount' => '100']), $this->cost(['description' => 'Port'])]]);
        $first = PurchaseExpense::query()->orderBy('id')->first();

        // The day's rate moves, but the expense that stays keeps the one it was given.
        $this->setRate('60.000000');
        $this->putJson($this->url("/{$id}"), $this->data(['expenses' => [$this->cost(['id' => $first->id, 'currency' => 'USD', 'amount' => '200'])]]))
            ->assertOk()->assertJsonCount(1, 'expenses')
            ->assertJsonPath('expenses.0.id', $first->id)->assertJsonPath('expenses.0.exchange_rate', '58.500000')
            ->assertJsonPath('expenses.0.amount_dop', '11700.00');
        $this->assertSame(1, PurchaseExpense::query()->count());

        // Sending none removes them all.
        $this->putJson($this->url("/{$id}"), $this->data())->assertOk()->assertJsonCount(0, 'expenses')->assertJsonPath('expenses_total_dop', '0.00');
        $this->assertSame(0, PurchaseExpense::query()->count());
    }

    public function test_a_dollar_expense_is_blocked_without_the_rate_of_the_day(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['expenses' => [$this->cost(['currency' => 'USD'])]]))->assertUnprocessable();
        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_expenses_are_checked(): void
    {
        $this->as(ProjectRole::Operator);
        $other = Project::factory()->create();
        $foreign = app(CurrentProject::class)->runAs($other, fn () => ExpenseCategory::query()->create(['name' => 'Freight']));
        $own = $this->draft(['expenses' => [$this->cost()]]);
        $otherPurchase = $this->draft(['expenses' => [$this->cost()]]);
        $foreignExpense = PurchaseExpense::query()->where('purchase_id', $otherPurchase)->value('id');

        $this->postJson($this->url(), $this->data(['expenses' => [$this->cost(['description' => '', 'amount' => '0'])]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['expenses.0.description', 'expenses.0.amount']);
        $this->postJson($this->url(), $this->data(['expenses' => [$this->cost(['expense_category_id' => $foreign->id])]]))
            ->assertUnprocessable()->assertJsonValidationErrors('expenses.0.expense_category_id');
        $this->putJson($this->url("/{$own}"), $this->data(['expenses' => [$this->cost(['id' => $foreignExpense])]]))
            ->assertUnprocessable()->assertJsonValidationErrors('expenses.0.id');
    }

    public function test_deleting_a_draft_removes_its_expenses_and_used_types_are_kept(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->draft(['expenses' => [$this->cost(['supplier_id' => $this->supplier->id])]]);
        $category = ExpenseCategory::query()->withoutGlobalScopes()->where('project_id', $this->project->id)->where('name', 'Freight')->firstOrFail();
        $base = "/api/projects/{$this->project->id}";
        $this->deleteJson("{$base}/expense-categories/{$category->id}")->assertStatus(409);
        $this->deleteJson($this->url("/{$id}"))->assertNoContent();
        $this->assertSame(0, PurchaseExpense::query()->count());
        $this->deleteJson("{$base}/expense-categories/{$category->id}")->assertNoContent();
    }

    /** Two lines in pesos: 20 boxes of 10 at 150.50 (200 units, 3010.00) and 5 loose units at 12 (60.00). */
    /**
     * @param  list<array<string, mixed>>|null  $expenses
     * @param  list<string|null>  $linePercents
     * @return TestResponse<JsonResponse>
     */
    private function shared(string $method, ?array $expenses = null, array $linePercents = [null, null]): TestResponse
    {
        $this->setRate('58.500000');
        $this->as(ProjectRole::Operator);
        $second = app(CurrentProject::class)->runAs($this->project, fn () => Product::query()->firstOrCreate(['code' => 'SOA-001'], [
            'name' => 'Soap', 'category_id' => $this->product->category_id, 'unit_id' => $this->product->unit_id,
            'itbis_applies' => true, 'tracks_expiry' => false, 'min_stock' => '0', 'active' => true, 'weight_per_unit' => '2',
        ]));
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->update(['weight_per_unit' => '1']));

        return $this->postJson($this->url(), $this->data([
            'proration_method' => $method,
            'lines' => [
                $this->line(['proration_percent' => $linePercents[0]]),
                $this->line(['product_id' => $second->id, 'packaging_id' => null, 'quantity' => '5', 'unit_cost' => '12', 'expiry_date' => null, 'proration_percent' => $linePercents[1]]),
            ],
            'expenses' => $expenses ?? [$this->cost(['amount' => '2060.00'])],
        ]));
    }

    public function test_expenses_are_shared_by_quantity_by_default(): void
    {
        // 200 and 5 base units share 2060.00: 2009.76 and 50.24.
        $this->shared('quantity')->assertCreated()
            ->assertJsonPath('proration_method', 'quantity')
            ->assertJsonPath('lines.0.base_quantity', '200.000')->assertJsonPath('lines.1.base_quantity', '5.000')
            ->assertJsonPath('lines.0.allocated_dop', '2009.76')->assertJsonPath('lines.1.allocated_dop', '50.24')
            ->assertJsonPath('lines.0.original_unit_cost_dop', '15.0500') // 150.50 per box of 10
            ->assertJsonPath('lines.0.final_unit_cost_dop', '25.0988') // (3010.00 + 2009.76) / 200
            ->assertJsonPath('lines.1.final_unit_cost_dop', '22.0480');
    }

    public function test_a_purchase_without_a_method_takes_the_one_of_the_project(): void
    {
        $this->setRate();
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data())->assertCreated()->assertJsonPath('proration_method', 'quantity');
        $this->project->forceFill(['proration_method' => 'value'])->save();
        $this->postJson($this->url(), $this->data())->assertCreated()->assertJsonPath('proration_method', 'value');
    }

    public function test_expenses_can_be_shared_by_value(): void
    {
        // Costs of 3010.00 and 60.00; 2060.00 shared in that proportion.
        $this->shared('value')->assertCreated()
            ->assertJsonPath('lines.0.share', '98.05')->assertJsonPath('lines.0.allocated_dop', '2019.74')
            ->assertJsonPath('lines.1.allocated_dop', '40.26');
    }

    public function test_expenses_can_be_shared_by_weight(): void
    {
        // 200 x 1 kg and 5 x 2 kg: 200 against 10.
        $this->shared('weight')->assertCreated()
            ->assertJsonPath('lines.0.allocated_dop', '1961.90')->assertJsonPath('lines.1.allocated_dop', '98.10');
    }

    public function test_weight_needs_every_product_to_have_a_weight(): void
    {
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), $this->data(['proration_method' => 'weight', 'expenses' => [$this->cost()]]))
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.product_id');
        // Without expenses there is nothing to share, so the method does not matter.
        $this->setRate();
        $this->postJson($this->url(), $this->data(['proration_method' => 'weight']))->assertCreated();
    }

    public function test_manual_percentages_must_add_up_to_100(): void
    {
        $this->shared('manual', null, ['60', '40'])->assertCreated()
            ->assertJsonPath('lines.0.allocated_dop', '1236.00')->assertJsonPath('lines.1.allocated_dop', '824.00')
            ->assertJsonPath('lines.0.proration_percent', '60.00');

        $this->shared('manual', null, ['60', '30'])->assertUnprocessable()->assertJsonValidationErrors('proration_method');
    }

    public function test_a_dollar_expense_is_shared_in_pesos(): void
    {
        $this->shared('quantity', [$this->cost(['currency' => 'USD', 'amount' => '100'])])->assertCreated()
            ->assertJsonPath('lines.0.allocated_dop', '5707.32')->assertJsonPath('lines.1.allocated_dop', '142.68');
    }

    public function test_confirming_receives_each_line_as_a_batch_at_its_final_cost(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft(['expenses' => [$this->cost(['amount' => '2000.00'])]]);

        // 20 boxes of 10 = 200 units; 3010.00 + 2000.00 = 5010.00, so 25.0500 a unit.
        $response = $this->postJson($this->url("/{$id}/confirm"))->assertOk();

        $response->assertJsonPath('status', 'confirmed')->assertJsonPath('number', 'PUR-000001')
            ->assertJsonPath('editable', false)
            ->assertJsonPath('lines.0.final_unit_cost_dop', '25.0500')
            // The project's default margin of 30% over that cost.
            ->assertJsonPath('lines.0.suggested_price', '35.7857')->assertJsonPath('lines.0.expected_margin', '30.00');
        $batch = Batch::query()->firstOrFail();
        $this->assertSame('25.0500', $batch->unit_cost);
        $this->assertSame('L-2026-1', $batch->batch_number);
        $this->assertSame('200.000', app(StockLedger::class)->balance($batch, $this->location));
        $this->assertSame('confirmed', Purchase::query()->find($id)->status->value);
    }

    public function test_a_dollar_purchase_enters_inventory_in_pesos(): void
    {
        $this->setRate('58.500000');
        $this->as(ProjectRole::Operator);
        $id = $this->draft(['currency' => 'USD', 'lines' => [$this->line(['packaging_id' => null, 'quantity' => '4', 'unit_cost' => '10'])]]);

        $this->postJson($this->url("/{$id}/confirm"))->assertOk()->assertJsonPath('lines.0.final_unit_cost_dop', '585.0000');
        $this->assertSame('585.0000', Batch::query()->firstOrFail()->unit_cost);
    }

    public function test_the_product_percent_wins_over_the_default_of_the_project(): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => $this->product->update(['profit_percent' => '50']));
        $this->as(ProjectRole::Operator);
        $id = $this->draft(['lines' => [$this->line(['packaging_id' => null, 'quantity' => '1', 'unit_cost' => '10'])]]);

        $this->postJson($this->url("/{$id}/confirm"))->assertOk()
            ->assertJsonPath('lines.0.suggested_price', '20.0000')->assertJsonPath('lines.0.expected_margin', '50.00');
    }

    public function test_a_purchase_is_confirmed_once_and_then_nobody_edits_it(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();
        $this->postJson($this->url("/{$id}/confirm"))->assertOk();

        $this->postJson($this->url("/{$id}/confirm"))->assertStatus(409);
        $this->putJson($this->url("/{$id}"), $this->data())->assertStatus(409);
        $this->as(ProjectRole::Admin)->putJson($this->url("/{$id}"), $this->data())->assertStatus(409);
        $this->deleteJson($this->url("/{$id}"))->assertStatus(409);
        $this->assertSame(1, Batch::query()->count());
    }

    public function test_numbers_are_handed_out_on_confirming_in_order(): void
    {
        $this->as(ProjectRole::Operator);
        $first = $this->draft();
        $second = $this->draft();

        $this->postJson($this->url("/{$second}/confirm"))->assertJsonPath('number', 'PUR-000001');
        $this->postJson($this->url("/{$first}/confirm"))->assertJsonPath('number', 'PUR-000002');
    }

    public function test_a_line_whose_location_was_switched_off_stops_the_confirmation(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();
        app(CurrentProject::class)->runAs($this->project, fn () => $this->location->update(['active' => false]));

        $this->postJson($this->url("/{$id}/confirm"))->assertUnprocessable();
        $this->assertSame(0, Batch::query()->count());
        $this->assertSame(PurchaseStatus::Draft, Purchase::query()->find($id)->status);
    }

    public function test_only_who_may_edit_the_draft_confirms_it_and_viewers_cannot(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();

        $this->as(ProjectRole::Operator)->postJson($this->url("/{$id}/confirm"))->assertForbidden();
        $this->as(ProjectRole::Viewer)->postJson($this->url("/{$id}/confirm"))->assertForbidden();
        $this->as(ProjectRole::Admin)->postJson($this->url("/{$id}/confirm"))->assertOk();
    }

    public function test_a_container_can_be_received_in_several_sessions(): void
    {
        $this->as(ProjectRole::Operator);
        // The invoice says 20 boxes; nothing has been counted yet.
        $id = $this->draft(['lines' => [$this->line(['quantity' => '0', 'expected_quantity' => '20'])], 'expenses' => [$this->cost()]]);

        $this->getJson($this->url("/{$id}"))->assertJsonPath('lines.0.quantity', '0.000')->assertJsonPath('lines.0.expected_quantity', '20.000')
            ->assertJsonPath('lines.0.allocated_dop', '0.00')->assertJsonPath('lines.0.final_unit_cost_dop', '15.0500');

        // Nothing received, so it cannot be confirmed yet.
        $this->postJson($this->url("/{$id}/confirm"))->assertUnprocessable();
        $this->assertSame(0, Batch::query()->count());

        $lineId = Purchase::query()->find($id)->lines->first()->id;
        $this->putJson($this->url("/{$id}"), $this->data(['lines' => [$this->line(['id' => $lineId, 'quantity' => '18', 'expected_quantity' => '20'])]]))
            ->assertOk()->assertJsonPath('lines.0.quantity', '18.000');
        $this->postJson($this->url("/{$id}/confirm"))->assertOk()->assertJsonPath('lines.0.expected_quantity', '20.000');
        $this->assertSame('180.000', app(StockLedger::class)->balance(Batch::query()->firstOrFail(), $this->location));
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/purchases');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/purchases', $this->data());
    }

    public function test_used_things_are_kept(): void
    {
        $this->as(ProjectRole::Operator);
        $this->draft();
        $base = "/api/projects/{$this->project->id}";

        $this->as(ProjectRole::Admin);
        $this->deleteJson("{$base}/suppliers/{$this->supplier->id}")->assertStatus(409);
        $this->deleteJson("{$base}/products/{$this->product->id}/packagings/{$this->box->id}")->assertStatus(409);
        $this->deleteJson("{$base}/locations/{$this->location->id}")->assertStatus(409);
    }

    public function test_changes_go_to_the_audit_log(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();
        $this->putJson($this->url("/{$id}"), $this->data(['origin' => 'Haina']));

        $events = Activity::query()->where('log_name', 'purchases')->where('subject_id', $id)->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'updated'], $events);
        $this->assertGreaterThan(0, Activity::query()->where('log_name', 'purchase_lines')->count());
    }

    public function test_voiding_a_confirmed_purchase_takes_its_goods_out_and_keeps_the_record(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();
        $this->postJson($this->url("/{$id}/confirm"))->assertOk();
        $batch = Batch::query()->firstOrFail();
        $this->assertSame('200.000', app(StockLedger::class)->balance($batch, $this->location));

        $this->postJson($this->url("/{$id}/void"), [])->assertJsonValidationErrors('reason');
        $this->postJson($this->url("/{$id}/void"), ['reason' => 'Wrong supplier'])
            ->assertOk()->assertJsonPath('status', 'voided')->assertJsonPath('voided.reason', 'Wrong supplier')
            ->assertJsonPath('number', 'PUR-000001');

        $this->assertSame('0.000', app(StockLedger::class)->balance($batch, $this->location));
        $this->postJson($this->url("/{$id}/void"), ['reason' => 'Again'])->assertStatus(409);
        $this->getJson($this->url('?status=voided'))->assertJsonPath('meta.total', 1);
    }

    public function test_a_purchase_whose_goods_were_already_touched_cannot_be_voided(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();
        $this->postJson($this->url("/{$id}/confirm"))->assertOk();
        $batch = Batch::query()->firstOrFail();
        app(StockLedger::class)->issue($batch, $this->location, '1');

        $this->postJson($this->url("/{$id}/void"), ['reason' => 'Mistake'])->assertStatus(409);

        $this->assertSame('199.000', app(StockLedger::class)->balance($batch, $this->location));
        $this->assertSame('confirmed', Purchase::query()->find($id)->status->value);
    }

    public function test_a_draft_cannot_be_voided_and_a_viewer_cannot_void(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();
        $this->postJson($this->url("/{$id}/void"), ['reason' => 'Mistake'])->assertStatus(409);

        $this->postJson($this->url("/{$id}/confirm"))->assertOk();
        $this->as(ProjectRole::Viewer)->postJson($this->url("/{$id}/void"), ['reason' => 'No right'])->assertForbidden();
    }

    public function test_an_admin_deletes_a_voided_purchase_but_never_a_confirmed_one(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft(['expenses' => [$this->cost(['amount' => '2000.00'])]]);
        $this->postJson($this->url("/{$id}/confirm"))->assertOk();

        $this->as(ProjectRole::Admin)->deleteJson($this->url("/{$id}"))->assertStatus(409);
        $this->postJson($this->url("/{$id}/void"), ['reason' => 'Wrong supplier'])->assertOk();
        $this->as(ProjectRole::Operator)->deleteJson($this->url("/{$id}"))->assertForbidden();
        $this->as(ProjectRole::Admin)->deleteJson($this->url("/{$id}"))->assertNoContent();

        $this->assertSame(0, Purchase::query()->count());
        $this->assertSame(0, PurchaseExpense::query()->count());
        // The stock history stays: the receipt and its reversal.
        $this->assertSame('0.000', app(StockLedger::class)->balance(Batch::query()->firstOrFail(), $this->location));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function correctionData(array $overrides = []): array
    {
        return $this->data($overrides + ['reason' => 'Supplier invoice was wrong']);
    }

    public function test_an_admin_corrects_a_confirmed_purchase_and_the_stock_and_costs_follow(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();
        $this->postJson($this->url("/{$id}/confirm"))->assertOk();
        $lineId = Purchase::query()->findOrFail($id)->lines()->firstOrFail()->id;

        // 25 boxes of 10 at 160 a box: 250 units at 16.0000 each.
        $this->as(ProjectRole::Admin)->putJson($this->url("/{$id}/correct"), $this->correctionData([
            'supplier_invoice' => 'A-1001-FIXED',
            'lines' => [$this->line(['id' => $lineId, 'quantity' => '25', 'unit_cost' => '160.0000'])],
        ]))
            ->assertOk()
            ->assertJsonPath('status', 'confirmed')->assertJsonPath('number', 'PUR-000001')
            ->assertJsonPath('supplier_invoice', 'A-1001-FIXED')
            ->assertJsonPath('corrected.reason', 'Supplier invoice was wrong')
            ->assertJsonPath('lines.0.final_unit_cost_dop', '16.0000');

        $batches = Batch::query()->orderBy('id')->get();
        $this->assertCount(2, $batches);
        $this->assertSame('0.000', app(StockLedger::class)->balance($batches[0], $this->location));
        $this->assertSame('250.000', app(StockLedger::class)->balance($batches[1], $this->location));
        $this->assertSame($batches[1]->id, Purchase::query()->findOrFail($id)->lines()->firstOrFail()->batch_id);
        // The number is not given out again.
        $this->assertSame(1, Purchase::query()->count());
    }

    public function test_a_purchase_can_be_corrected_more_than_once(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();
        $this->postJson($this->url("/{$id}/confirm"))->assertOk();
        $lineId = Purchase::query()->findOrFail($id)->lines()->firstOrFail()->id;

        $this->as(ProjectRole::Admin);
        $this->putJson($this->url("/{$id}/correct"), $this->correctionData(['lines' => [$this->line(['id' => $lineId, 'quantity' => '10'])]]))->assertOk();
        $this->putJson($this->url("/{$id}/correct"), $this->correctionData(['lines' => [$this->line(['id' => $lineId, 'quantity' => '12'])]]))->assertOk();

        $current = Batch::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame('120.000', app(StockLedger::class)->balance($current, $this->location));
        $this->assertSame('0.000', app(StockLedger::class)->balance(Batch::query()->orderBy('id')->firstOrFail(), $this->location));
    }

    public function test_a_purchase_whose_goods_were_sold_cannot_be_corrected(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();
        $this->postJson($this->url("/{$id}/confirm"))->assertOk();
        $lineId = Purchase::query()->findOrFail($id)->lines()->firstOrFail()->id;
        app(StockLedger::class)->issue(Batch::query()->firstOrFail(), $this->location, '1');

        $this->as(ProjectRole::Admin)->putJson($this->url("/{$id}/correct"), $this->correctionData(['lines' => [$this->line(['id' => $lineId, 'quantity' => '30'])]]))
            ->assertStatus(409);

        $this->assertSame('199.000', app(StockLedger::class)->balance(Batch::query()->firstOrFail(), $this->location));
        $this->assertSame(1, Batch::query()->count());
    }

    public function test_only_an_admin_corrects_and_only_a_confirmed_purchase_with_a_reason(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->draft();
        $this->putJson($this->url("/{$id}/correct"), $this->correctionData())->assertForbidden();

        $this->as(ProjectRole::Admin)->putJson($this->url("/{$id}/correct"), $this->correctionData())->assertStatus(409);
        $this->postJson($this->url("/{$id}/confirm"))->assertOk();
        $this->putJson($this->url("/{$id}/correct"), $this->correctionData(['reason' => '']))->assertJsonValidationErrors('reason');
        $this->postJson($this->url("/{$id}/void"), ['reason' => 'Mistake'])->assertOk();
        $this->putJson($this->url("/{$id}/correct"), $this->correctionData())->assertStatus(409);
    }

    public function test_a_corrected_dollar_purchase_keeps_the_rate_it_was_made_at(): void
    {
        $this->as(ProjectRole::Operator);
        $this->setRate('58.500000');
        $id = $this->draft(['currency' => 'USD', 'lines' => [$this->line(['unit_cost' => '10.0000'])]]);
        $this->postJson($this->url("/{$id}/confirm"))->assertOk();
        $lineId = Purchase::query()->findOrFail($id)->lines()->firstOrFail()->id;

        // Another day, another rate: the correction still uses the one of the purchase.
        $this->setRate('60.000000');
        $this->as(ProjectRole::Admin)->putJson($this->url("/{$id}/correct"), $this->correctionData([
            'currency' => 'USD', 'lines' => [$this->line(['id' => $lineId, 'unit_cost' => '12.0000'])],
        ]))->assertOk()->assertJsonPath('exchange_rate', '58.500000');
    }
}
