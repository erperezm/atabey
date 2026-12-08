<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Money\DailyRates;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The books follow purchases and expenses: inventory, debts, expense accounts, voids (ATB-16.3, ATB-16.5). */
class PurchaseEntriesTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private Location $location;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->project = Project::factory()->create();
        $this->location = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        $this->supplier = app(CurrentProject::class)->runAs($this->project, fn () => Supplier::query()->create([
            'document_type' => 'rnc', 'document_number' => '131234569', 'name' => 'Agro Import SRL', 'currency' => 'DOP', 'credit_days' => 30,
        ]));
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, ProjectRole::Admin);
        $this->actingAs($user, 'web');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function url(string $path): string
    {
        return "/api/projects/{$this->project->id}{$path}";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function purchase(array $overrides = []): array
    {
        return array_merge([
            'purchase_date' => '2026-12-05', 'supplier_id' => $this->supplier->id, 'kind' => 'container',
            'payment_terms' => 'cash', 'currency' => 'DOP',
            'lines' => [[
                'product_id' => $this->product->id, 'quantity' => '10', 'unit_cost' => '100.0000',
                'expiry_date' => '2027-12-01', 'location_id' => $this->location->id,
            ]],
        ], $overrides);
    }

    private function confirmedPurchase(array $overrides = []): int
    {
        $id = $this->postJson($this->url('/purchases'), $this->purchase($overrides))->assertCreated()->json('id');
        $this->postJson($this->url("/purchases/{$id}/confirm"))->assertOk();

        return $id;
    }

    private function category(string $name): ExpenseCategory
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => ExpenseCategory::query()->where('name', $name)->firstOrFail());
    }

    private function confirmedExpense(string $terms = 'cash', string $category = 'Rent'): int
    {
        $data = [
            'expense_date' => '2026-12-05', 'expense_category_id' => $this->category($category)->id, 'description' => 'December',
            'amount' => 15000, 'currency' => 'DOP', 'payment_terms' => $terms,
        ] + ($terms === 'credit' ? ['supplier_id' => $this->supplier->id] : []);
        $id = $this->postJson($this->url('/expenses'), $data)->assertCreated()->json('id');
        $this->postJson($this->url("/expenses/{$id}/confirm"))->assertOk();

        return $id;
    }

    /**
     * Net balance (debit less credit) of every account the books touched, by account code.
     *
     * @return array<string, string>
     */
    private function books(): array
    {
        return app(CurrentProject::class)->runAs($this->project, function (): array {
            $net = [];
            foreach (JournalLine::query()->with('account')->get() as $line) {
                $code = $line->account->code;
                $net[$code] = ($net[$code] ?? BigDecimal::zero())->plus($line->debit)->minus($line->credit);
            }
            ksort($net);

            $books = [];
            foreach ($net as $code => $amount) {
                if (! $amount->isZero()) {
                    $books[$code] = (string) $amount->toScale(2);
                }
            }

            return $books;
        });
    }

    public function test_a_cash_purchase_puts_goods_and_container_costs_into_inventory(): void
    {
        $cost = $this->category('Fuel');
        $this->confirmedPurchase(['expenses' => [['expense_category_id' => $cost->id, 'description' => 'Freight', 'currency' => 'DOP', 'amount' => '500.00']]]);

        $this->assertSame(['1101' => '-1500.00', '1301' => '1500.00'], $this->books());
    }

    public function test_a_credit_purchase_is_owed_to_a_local_supplier(): void
    {
        $this->confirmedPurchase(['payment_terms' => 'credit', 'due_date' => '2027-01-05']);

        $this->assertSame(['1301' => '1000.00', '2101' => '-1000.00'], $this->books());
    }

    public function test_a_dollar_credit_purchase_is_owed_abroad_in_pesos_at_its_rate(): void
    {
        $rate = '58.500000';
        app(CurrentProject::class)->runAs($this->project, fn () => app(DailyRates::class)->set('2026-12-08', $rate, null));
        $this->confirmedPurchase(['payment_terms' => 'credit', 'currency' => 'USD', 'due_date' => '2027-01-05']);

        $this->assertSame(['1301' => '58500.00', '2102' => '-58500.00'], $this->books());
    }

    public function test_voiding_a_purchase_reverses_its_entry(): void
    {
        $id = $this->confirmedPurchase();

        $this->postJson($this->url("/purchases/{$id}/void"), ['reason' => 'Wrong supplier'])->assertOk();

        $this->assertSame([], $this->books());
        $this->assertSame(2, app(CurrentProject::class)->runAs($this->project, fn () => JournalEntry::query()->count()));
    }

    public function test_correcting_a_purchase_replaces_its_entry(): void
    {
        $id = $this->confirmedPurchase();

        $this->putJson($this->url("/purchases/{$id}/correct"), $this->purchase([
            'lines' => [['product_id' => $this->product->id, 'quantity' => '5', 'unit_cost' => '100.0000', 'expiry_date' => '2027-12-01', 'location_id' => $this->location->id]],
            'reason' => 'Only five arrived',
        ]))->assertOk();

        $this->assertSame(['1101' => '-500.00', '1301' => '500.00'], $this->books());
    }

    public function test_an_expense_goes_to_the_account_of_its_category(): void
    {
        $this->confirmedExpense('cash', 'Rent');
        $this->confirmedExpense('credit', 'Fuel');

        $this->assertSame(['1101' => '-15000.00', '2101' => '-15000.00', '6101' => '15000.00', '6107' => '15000.00'], $this->books());
    }

    public function test_an_expense_without_an_account_goes_to_general_expenses_and_a_void_reverses_it(): void
    {
        $category = $this->category('Other');
        app(CurrentProject::class)->runAs($this->project, fn () => $category->update(['account_id' => null]));
        $id = $this->confirmedExpense('cash', 'Other');
        $this->assertSame(['1101' => '-15000.00', '6113' => '15000.00'], $this->books());

        $this->postJson($this->url("/expenses/{$id}/void"), ['reason' => 'Duplicate'])->assertOk();

        $this->assertSame([], $this->books());
    }

    public function test_the_account_of_a_category_is_chosen_among_active_expense_accounts(): void
    {
        $category = $this->category('Rent');
        $find = fn (string $code): Account => app(CurrentProject::class)->runAs($this->project, fn () => Account::query()->where('code', $code)->firstOrFail());
        $url = $this->url("/expense-categories/{$category->id}");

        $this->patchJson($url, ['name' => 'Rent', 'account_id' => $find('1101')->id])->assertJsonValidationErrors('account_id');
        $this->patchJson($url, ['name' => 'Rent', 'account_id' => $find('6111')->id])->assertOk()->assertJsonPath('account_id', $find('6111')->id);
        $this->patchJson($url, ['name' => 'Rent'])->assertOk()->assertJsonPath('account_id', $find('6111')->id);
        $this->patchJson($url, ['name' => 'Rent', 'account_id' => null])->assertOk()->assertJsonPath('account_id', null);
    }

    public function test_an_account_used_by_a_category_is_neither_switched_off_nor_deleted(): void
    {
        $rent = app(CurrentProject::class)->runAs($this->project, fn () => Account::query()->where('code', '6101')->firstOrFail());

        $this->patchJson($this->url("/accounts/{$rent->id}"), ['name' => 'Alquiler', 'active' => false])->assertStatus(409);
    }
}
