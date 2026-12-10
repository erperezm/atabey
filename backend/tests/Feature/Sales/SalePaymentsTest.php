<?php

namespace Tests\Feature\Sales;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockLedger;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** What a sale is paid at the till or owed on credit, and the receivables list (ATB-13.6, ATB-11.1). */
class SalePaymentsTest extends TestCase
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

    private function customer(int $creditDays = 30, ?string $limit = null): Customer
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->create([
            'name' => 'Ana', 'preferred_channels' => [], 'credit_days' => $creditDays, 'credit_limit' => $limit,
        ]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  array<string, mixed>  $line
     */
    private function sold(array $overrides = [], array $line = []): int
    {
        return $this->postJson($this->url(), $this->sale($line, $overrides))->assertCreated()->json('id');
    }

    private function row(int $id): Sale
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Sale::query()->findOrFail($id));
    }

    /** @return list<array<string, mixed>> */
    private function tillPayments(): array
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => CustomerPayment::query()->orderBy('id')->get()->map->toArray()->all());
    }

    public function test_a_cash_sale_is_paid_at_the_till(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale([], ['payment_method' => 'card']))->assertCreated()
            ->assertJsonPath('total', '236.00')
            ->assertJsonPath('amount_paid', '236.00')
            ->assertJsonPath('due_date', null);

        $payments = $this->tillPayments();
        $this->assertCount(1, $payments);
        $this->assertSame('236.00', $payments[0]['amount']);
        $this->assertSame('card', $payments[0]['method']);
        $this->assertNull($payments[0]['customer_id']);
    }

    public function test_a_cash_sale_without_a_method_is_paid_in_cash(): void
    {
        $this->as(ProjectRole::Operator);
        $this->sold();

        $this->assertSame('cash', $this->tillPayments()[0]['method']);
    }

    public function test_an_unknown_payment_method_is_refused(): void
    {
        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale([], ['payment_method' => 'bitcoin']))
            ->assertStatus(422)->assertJsonValidationErrors('payment_method');
    }

    public function test_a_credit_sale_owes_its_total_until_the_customers_credit_days_pass(): void
    {
        $customer = $this->customer(45);

        $this->as(ProjectRole::Operator)->postJson($this->url(), $this->sale([], ['payment_type' => 'credit', 'customer_id' => $customer->id, 'sold_on' => '2026-12-01']))
            ->assertCreated()
            ->assertJsonPath('amount_paid', '0.00')
            ->assertJsonPath('due_date', '2027-01-15')
            ->assertJsonPath('warnings', []);

        $this->assertSame([], $this->tillPayments());
    }

    public function test_a_credit_sale_warns_when_the_customer_goes_over_the_limit_or_has_overdue_invoices(): void
    {
        $customer = $this->customer(30, '300.00');
        // Warnings only show while credit is not suspended, so this customer is never suspended.
        $customer->forceFill(['suspend_after_days' => null])->save();
        $this->as(ProjectRole::Operator);
        $credit = ['payment_type' => 'credit', 'customer_id' => $customer->id];

        $this->postJson($this->url(), $this->sale([], $credit))->assertCreated()->assertJsonPath('warnings', []);
        $this->postJson($this->url(), $this->sale([], $credit))->assertCreated()->assertJsonPath('warnings', ['over_credit_limit']);

        $this->postJson($this->url(), $this->sale([], $credit + ['sold_on' => '2026-01-01']))->assertCreated();
        $this->postJson($this->url(), $this->sale([], $credit))->assertCreated()
            ->assertJsonPath('warnings', ['over_credit_limit', 'has_overdue_invoices']);
    }

    public function test_credit_is_suspended_for_a_customer_with_an_invoice_overdue_more_than_30_days(): void
    {
        $customer = $this->customer(10);
        $this->as(ProjectRole::Operator);
        $credit = ['payment_type' => 'credit', 'customer_id' => $customer->id];

        // Due 40 days ago minus the 10 credit days: overdue by 30 days exactly is still allowed.
        $this->postJson($this->url(), $this->sale([], $credit + ['sold_on' => now()->subDays(40)->toDateString()]))->assertCreated();
        $this->postJson($this->url(), $this->sale([], $credit))->assertCreated();

        // One more day overdue and credit is suspended, but cash sales still go through.
        app(CurrentProject::class)->runAs($this->project, fn () => Sale::query()->where('customer_id', $customer->id)->orderBy('id')->firstOrFail()
            ->forceFill(['due_date' => now()->subDays(31)->toDateString()])->save());
        $this->postJson($this->url(), $this->sale([], $credit))
            ->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->postJson($this->url(), $this->sale([], ['customer_id' => $customer->id]))->assertCreated();
        $this->getJson($this->url("/customers/{$customer->id}"))->assertJsonPath('credit_suspended', true);
    }

    public function test_credit_comes_back_when_the_overdue_invoice_is_paid_or_the_limit_is_off_for_the_customer(): void
    {
        $customer = $this->customer(10);
        $this->as(ProjectRole::Operator);
        $credit = ['payment_type' => 'credit', 'customer_id' => $customer->id];
        $old = $this->sold($credit + ['sold_on' => now()->subDays(60)->toDateString()]);
        $this->postJson($this->url(), $this->sale([], $credit))->assertUnprocessable();

        // The customer's own setting decides: empty means never suspend.
        $this->as(ProjectRole::Admin)->patchJson($this->url("/customers/{$customer->id}"), [
            'name' => 'Ana', 'credit_days' => 10, 'suspend_after_days' => null,
        ])->assertOk()->assertJsonPath('suspend_after_days', null)->assertJsonPath('credit_suspended', false);
        $this->postJson($this->url(), $this->sale([], $credit))->assertCreated();

        // A longer limit also lifts it: 60 days overdue is not more than 90.
        $this->patchJson($this->url("/customers/{$customer->id}"), [
            'name' => 'Ana', 'credit_days' => 10, 'suspend_after_days' => 90,
        ])->assertOk();
        $this->postJson($this->url(), $this->sale([], $credit))->assertCreated();
        $this->patchJson($this->url("/customers/{$customer->id}"), [
            'name' => 'Ana', 'credit_days' => 10, 'suspend_after_days' => 30,
        ])->assertOk()->assertJsonPath('credit_suspended', true);

        // Paying the old invoice lifts it again.
        app(CurrentProject::class)->runAs($this->project, fn () => Sale::query()->whereKey($old)->update(['amount_paid' => $this->row($old)->total]));
        $this->patchJson($this->url("/customers/{$customer->id}"), [
            'name' => 'Ana', 'credit_days' => 10, 'suspend_after_days' => 30,
        ])->assertOk()->assertJsonPath('credit_suspended', false);
    }

    public function test_a_new_customer_is_suspended_after_30_days_by_default_and_the_value_is_validated(): void
    {
        $this->as(ProjectRole::Admin);
        $this->postJson($this->url('/customers'), ['name' => 'Luis', 'credit_days' => 5])
            ->assertCreated()->assertJsonPath('suspend_after_days', 30);
        $this->postJson($this->url('/customers'), ['name' => 'Eva', 'credit_days' => 5, 'suspend_after_days' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('suspend_after_days');
    }

    public function test_voiding_a_cash_sale_voids_its_payment(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->sold();

        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Wrong customer'])->assertOk();

        $this->assertNotNull($this->tillPayments()[0]['voided_at']);
        $this->assertSame('0.00', $this->row($id)->amount_paid);
    }

    public function test_a_credit_sale_with_payments_cannot_be_voided(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Operator);
        $id = $this->sold(['payment_type' => 'credit', 'customer_id' => $customer->id]);
        app(CurrentProject::class)->runAs($this->project, fn () => $this->row($id)->forceFill(['amount_paid' => '100.00'])->save());

        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Mistake'])->assertStatus(409);
        $this->assertFalse($this->row($id)->isVoided());
    }

    public function test_correcting_a_cash_sale_moves_its_payment_with_the_new_total(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->sold();

        $this->putJson($this->url("/sales/{$id}/correct"), $this->sale(['quantity' => '4'], ['reason' => 'Customer took more']))->assertOk()
            ->assertJsonPath('total', '472.00')
            ->assertJsonPath('amount_paid', '472.00');

        $payments = $this->tillPayments();
        $this->assertCount(1, $payments);
        $this->assertSame('472.00', $payments[0]['amount']);
    }

    public function test_correcting_a_cash_sale_to_credit_removes_the_payment_and_sets_a_due_date(): void
    {
        $customer = $this->customer(10);
        $this->as(ProjectRole::Admin);
        $id = $this->sold(['sold_on' => '2026-12-01']);

        $this->putJson($this->url("/sales/{$id}/correct"), $this->sale([], ['payment_type' => 'credit', 'customer_id' => $customer->id, 'sold_on' => '2026-12-01', 'reason' => 'Was on credit']))->assertOk()
            ->assertJsonPath('amount_paid', '0.00')
            ->assertJsonPath('due_date', '2026-12-11');
        $this->assertSame([], $this->tillPayments());
    }

    public function test_a_credit_sale_with_payments_cannot_be_corrected_to_cash_or_below_what_was_paid(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Admin);
        $id = $this->sold(['payment_type' => 'credit', 'customer_id' => $customer->id]); // 236.00
        app(CurrentProject::class)->runAs($this->project, fn () => $this->row($id)->forceFill(['amount_paid' => '200.00'])->save());

        $this->putJson($this->url("/sales/{$id}/correct"), $this->sale([], ['reason' => 'To cash']))->assertStatus(409);
        $this->putJson($this->url("/sales/{$id}/correct"), $this->sale(['quantity' => '1'], ['payment_type' => 'credit', 'customer_id' => $customer->id, 'reason' => 'Less']))->assertStatus(409);

        $this->assertSame('236.00', $this->row($id)->total);
    }

    public function test_deleting_a_voided_sale_removes_its_payment(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->sold();
        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Wrong'])->assertOk();

        $this->deleteJson($this->url("/sales/{$id}"))->assertNoContent();

        $this->assertSame([], $this->tillPayments());
    }

    public function test_the_receivables_list_shows_credit_sales_with_their_balance(): void
    {
        $customer = $this->customer(30);
        $this->as(ProjectRole::Operator);
        $this->sold(['payment_type' => 'credit', 'customer_id' => $customer->id, 'sold_on' => '2026-12-01']);
        $this->sold(); // cash: not a receivable

        $this->getJson($this->url('/receivables'))->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.invoice', 'INV-000001')
            ->assertJsonPath('data.0.customer.name', 'Ana')
            ->assertJsonPath('data.0.total', '236.00')
            ->assertJsonPath('data.0.balance', '236.00')
            ->assertJsonPath('data.0.due_date', '2026-12-31')
            ->assertJsonPath('data.0.status', 'open');
    }

    public function test_the_receivables_list_filters_by_status_overdue_customer_and_search(): void
    {
        $customer = $this->customer(30);
        $customer->forceFill(['suspend_after_days' => null])->save();
        $this->as(ProjectRole::Operator);
        $late = $this->sold(['payment_type' => 'credit', 'customer_id' => $customer->id, 'sold_on' => '2026-01-01']);
        $paid = $this->sold(['payment_type' => 'credit', 'customer_id' => $customer->id]);
        $voided = $this->sold(['payment_type' => 'credit', 'customer_id' => $customer->id]);
        app(CurrentProject::class)->runAs($this->project, fn () => $this->row($paid)->forceFill(['amount_paid' => '236.00'])->save());
        $this->postJson($this->url("/sales/{$voided}/void"), ['reason' => 'Mistake'])->assertOk();

        $this->getJson($this->url('/receivables?status=open'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $late);
        $this->getJson($this->url('/receivables?status=paid'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $paid);
        $this->getJson($this->url('/receivables?status=voided'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.balance', '0.00');
        $this->getJson($this->url('/receivables?overdue=1'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.overdue', true);
        $this->getJson($this->url("/receivables?customer_id={$customer->id}"))->assertJsonPath('meta.total', 3);
        $this->getJson($this->url('/receivables?q=ana'))->assertJsonPath('meta.total', 3);
        $this->getJson($this->url('/receivables?q=zzz'))->assertJsonPath('meta.total', 0);
    }

    public function test_an_admin_moves_the_due_date_but_an_operator_cannot(): void
    {
        $customer = $this->customer();
        $this->as(ProjectRole::Admin);
        $id = $this->sold(['payment_type' => 'credit', 'customer_id' => $customer->id]);

        $this->patchJson($this->url("/receivables/{$id}"), ['due_date' => '2027-03-01'])->assertOk()->assertJsonPath('due_date', '2027-03-01');

        $this->as(ProjectRole::Operator);
        $this->patchJson($this->url("/receivables/{$id}"), ['due_date' => '2027-04-01'])->assertForbidden();
        $this->getJson($this->url("/receivables/{$id}"))->assertOk()->assertJsonPath('due_date', '2027-03-01');
    }

    public function test_a_cash_sale_is_not_a_receivable(): void
    {
        $this->as(ProjectRole::Admin);
        $id = $this->sold();

        $this->getJson($this->url("/receivables/{$id}"))->assertNotFound();
        $this->patchJson($this->url("/receivables/{$id}"), ['due_date' => '2027-03-01'])->assertNotFound();
    }

    public function test_receivables_of_another_project_are_not_reachable(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/receivables');
        $this->assertProjectIsolated('PATCH', '/api/projects/{project}/receivables/1', ['due_date' => '2027-01-01']);
    }
}
