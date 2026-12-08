<?php

namespace Tests\Feature\Accounting;

use App\Models\Location;
use App\Models\Payable;
use App\Models\Product;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Money\DailyRates;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\ReadsBooks;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The books follow what the business pays its suppliers, with the exchange difference (ATB-16.3, ATB-16.5). */
class SupplierPaymentEntriesTest extends TestCase
{
    use BuildsStock;
    use ReadsBooks;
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
        app(CurrentProject::class)->runAs($this->project, fn () => app(DailyRates::class)->set('2026-12-08', '58.000000', null));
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

    /** A confirmed credit purchase of 10 units at `$cost`; returns its payable. */
    private function debt(string $cost, string $currency): Payable
    {
        $id = $this->postJson($this->url('/purchases'), [
            'purchase_date' => '2026-12-05', 'supplier_id' => $this->supplier->id, 'kind' => 'container',
            'payment_terms' => 'credit', 'currency' => $currency, 'due_date' => '2027-01-05',
            'lines' => [['product_id' => $this->product->id, 'quantity' => '10', 'unit_cost' => $cost, 'expiry_date' => '2027-12-01', 'location_id' => $this->location->id]],
        ])->assertCreated()->json('id');
        $this->postJson($this->url("/purchases/{$id}/confirm"))->assertOk();

        return app(CurrentProject::class)->runAs($this->project, fn () => Payable::query()->where('source_id', $id)->firstOrFail());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payment(Payable $debt, string $amount, array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplier->id, 'paid_on' => '2026-12-08', 'method' => 'transfer', 'currency' => 'DOP',
            'allocations' => [['payable_id' => $debt->id, 'amount' => $amount]],
        ], $overrides);
    }

    public function test_paying_a_local_debt_moves_money_from_the_bank_to_payables(): void
    {
        $debt = $this->debt('100.0000', 'DOP');

        $this->postJson($this->url('/supplier-payments'), $this->payment($debt, '400.00'))->assertCreated();

        $this->assertSame(['1103' => '-400.00', '1301' => '1000.00', '2101' => '-600.00'], $this->books());
    }

    public function test_a_dollar_debt_paid_in_pesos_leaves_an_exchange_loss_and_a_void_takes_it_back(): void
    {
        $debt = $this->debt('10.0000', 'USD'); // 100 USD booked at 58 = 5,800.00
        Carbon::setTestNow('2026-12-10 10:00:00');
        app(CurrentProject::class)->runAs($this->project, fn () => app(DailyRates::class)->set('2026-12-10', '60.000000', null));

        $id = $this->postJson($this->url('/supplier-payments'), $this->payment($debt, '50.00', ['paid_on' => '2026-12-10']))->assertCreated()->json('id');

        // 50 USD booked at 58 = 2,900 leave payables; they cost 3,000 in pesos: 100 lost.
        $this->assertSame(['1103' => '-3000.00', '1301' => '5800.00', '2102' => '-2900.00', '6108' => '100.00'], $this->books());

        $this->postJson($this->url("/supplier-payments/{$id}/void"), ['reason' => 'Wrong account'])->assertOk();
        $this->assertSame(['1301' => '5800.00', '2102' => '-5800.00'], $this->books());
    }

    public function test_dollars_paid_from_the_dollar_account_and_a_cheaper_dollar_is_a_gain(): void
    {
        $debt = $this->debt('10.0000', 'USD');
        Carbon::setTestNow('2026-12-10 10:00:00');
        app(CurrentProject::class)->runAs($this->project, fn () => app(DailyRates::class)->set('2026-12-10', '56.000000', null));

        $this->postJson($this->url('/supplier-payments'), $this->payment($debt, '50.00', ['paid_on' => '2026-12-10', 'currency' => 'USD']))->assertCreated();

        $this->assertSame(['1104' => '-2800.00', '1301' => '5800.00', '2102' => '-2900.00', '4201' => '-100.00'], $this->books());
    }
}
