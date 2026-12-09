<?php

namespace Tests\Feature\Stats;

use App\Models\Customer;
use App\Models\DailyRate;
use App\Models\Project;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stats\Indicators\CashForecast;
use App\Stats\Indicators\CollectionDays;
use App\Stats\Indicators\ReceivablesAging;
use App\Stats\Indicators\SupplierCalendar;
use App\Stats\Period;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The statement indicators of the dashboard (ATB-14.6), on known data. Today is 2026-12-20, the period the 30 days up to it. */
class StatementIndicatorsTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private User $seller;

    private int $warehouseId;

    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));
        $this->project = Project::factory()->create();
        $this->warehouseId = $this->generalLocation($this->project)->warehouse_id;
        $this->seller = User::factory()->create();
        app(Members::class)->add($this->project, $this->seller, ProjectRole::Operator);
        app(CurrentProject::class)->set($this->project);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function period(): Period
    {
        return new Period(Carbon::parse('2026-11-21')->startOfDay(), Carbon::parse('2026-12-20')->startOfDay());
    }

    private function customer(string $name): Customer
    {
        return Customer::query()->create(['document_type' => 'cedula', 'document_number' => (string) (40000000000 + ++$this->number), 'name' => $name, 'preferred_channels' => [], 'credit_days' => 30]);
    }

    private function supplier(string $name): Supplier
    {
        return Supplier::query()->create(['document_type' => 'rnc', 'document_number' => (string) (131000000 + ++$this->number), 'name' => $name, 'currency' => 'DOP', 'credit_days' => 30]);
    }

    /** A credit sale, with what has been paid and the day of the last payment (a payment is recorded when there is one). */
    private function credit(Customer $customer, string $soldOn, string $dueOn, string $total, string $paid = '0', ?string $paidOn = null, bool $voided = false): Sale
    {
        $sale = Sale::query()->create([
            'number' => ++$this->number, 'idempotency_key' => "k{$this->number}", 'customer_id' => $customer->id, 'seller_id' => $this->seller->id,
            'warehouse_id' => $this->warehouseId, 'sold_on' => $soldOn, 'due_date' => $dueOn, 'payment_type' => 'credit',
            'subtotal' => $total, 'discount_total' => '0', 'itbis_total' => '0', 'total' => $total, 'cost_total' => '0', 'profit_total' => '0',
        ]);
        $sale->forceFill(['amount_paid' => $paid] + ($voided ? ['voided_at' => now(), 'void_reason' => 'test'] : []))->save();
        if ($paidOn !== null) {
            $paymentId = DB::table('customer_payments')->insertGetId([
                'project_id' => $this->project->id, 'number' => $this->number + 1000, 'customer_id' => $customer->id, 'paid_on' => $paidOn,
                'method' => 'cash', 'amount' => $paid, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('customer_payment_allocations')->insert([
                'project_id' => $this->project->id, 'customer_payment_id' => $paymentId, 'sale_id' => $sale->id, 'applied' => $paid, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $sale;
    }

    private function payable(Supplier $supplier, string $dueOn, string $amount, string $currency = 'DOP', string $paid = '0', string $status = 'open'): void
    {
        DB::table('payables')->insert([
            'project_id' => $this->project->id, 'source_type' => 'purchase', 'source_id' => ++$this->number, 'supplier_id' => $supplier->id,
            'issued_on' => '2026-11-01', 'due_date' => $dueOn, 'currency' => $currency, 'amount' => $amount, 'amount_paid' => $paid,
            'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_collection_days_compare_what_customers_took_with_what_they_were_given(): void
    {
        $ana = $this->customer('Ana');
        $beto = $this->customer('Beto');
        $this->credit($ana, '2026-11-25', '2026-12-25', '1000', '1000', '2026-12-15');   // Granted 30, took 20.
        $this->credit($ana, '2026-12-01', '2026-12-31', '500', '500', '2026-12-31');     // Granted 30, took 30 (paid on the due day).
        $this->credit($beto, '2026-12-01', '2026-12-16', '800', '800', '2026-12-19');    // Granted 15, took 18.
        $this->credit($beto, '2026-12-02', '2026-12-17', '300', '100', '2026-12-10');    // Not paid in full: ignored.
        $this->credit($beto, '2026-12-03', '2026-12-18', '300', '300', '2026-12-04', true); // Voided: ignored.
        $this->credit($ana, '2026-10-01', '2026-10-31', '100', '100', '2026-10-05');     // Outside the period.

        $indicator = app(CollectionDays::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('22.7', $indicator->value($this->period())); // (20 + 30 + 18) / 3 sales.
        $this->assertSame(['customer' => 'Beto', 'invoices' => '1', 'granted_days' => '15.0', 'collect_days' => '18.0', 'late_days' => '3.0'], $rows[0]);
        $this->assertSame(['customer' => 'Ana', 'invoices' => '2', 'granted_days' => '30.0', 'collect_days' => '25.0', 'late_days' => '-5.0'], $rows[1]);
    }

    public function test_receivables_are_aged_and_a_customer_over_thirty_days_late_is_marked(): void
    {
        $ana = $this->customer('Ana');
        $beto = $this->customer('Beto');
        $this->credit($ana, '2026-12-01', '2027-01-01', '600');                       // Not due yet.
        $this->credit($ana, '2026-11-01', '2026-12-10', '200', '50');                 // 10 days late, owes 150.
        $this->credit($beto, '2026-09-01', '2026-10-01', '250');                      // 80 days late.
        $this->credit($beto, '2026-12-19', '2027-01-18', '999', '0', null, true);     // Voided.
        $this->credit($beto, '2026-12-25', '2026-12-30', '999');                      // Sold after the end of the period.
        $this->credit($beto, '2026-11-01', '2026-11-30', '300', '300', '2026-11-30'); // Paid.

        $indicator = app(ReceivablesAging::class);
        $rows = $indicator->detail($this->period())['rows'];

        // 1000 owed, 400 of it late: 40%.
        $this->assertSame('40.00', $indicator->value($this->period()));
        $this->assertSame('Beto', $rows[0]['customer']);
        $this->assertSame(['d61_90' => '250.00', 'total' => '250.00', 'overdue_percent' => '100.00', 'suspend' => 'yes'], [
            'd61_90' => $rows[0]['d61_90'], 'total' => $rows[0]['total'], 'overdue_percent' => $rows[0]['overdue_percent'], 'suspend' => $rows[0]['suspend'],
        ]);
        $this->assertSame(['600.00', '150.00', '750.00', '20.00', 'no'], [$rows[1]['current'], $rows[1]['d1_30'], $rows[1]['total'], $rows[1]['overdue_percent'], $rows[1]['suspend']]);
    }

    public function test_the_supplier_calendar_lists_what_is_overdue_and_what_falls_due_in_thirty_days(): void
    {
        $agro = $this->supplier('Agro Import');
        $flete = $this->supplier('Fletes SRL');
        DailyRate::query()->create(['rate_date' => '2026-12-10', 'dop_per_usd' => '60']);
        $this->payable($agro, '2026-12-10', '1000', 'DOP', '200');   // Overdue, owes 800.
        $this->payable($agro, '2027-01-10', '500');                  // Due in 21 days.
        $this->payable($agro, '2027-02-10', '9999');                 // After the calendar.
        $this->payable($flete, '2026-12-30', '10', 'USD');           // 10 USD at 60.
        $this->payable($flete, '2026-12-25', '300', 'DOP', '0', 'voided'); // Voided.
        $this->payable($flete, '2026-12-25', '300', 'DOP', '300', 'paid'); // Paid.

        $indicator = app(SupplierCalendar::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('1900.00', $indicator->value($this->period()));
        $this->assertSame(['supplier' => 'Agro Import', 'overdue' => '800.00', 'next_30' => '500.00', 'total' => '1300.00', 'first_due' => '2026-12-10'], $rows[0]);
        $this->assertSame(['supplier' => 'Fletes SRL', 'overdue' => '0.00', 'next_30' => '600.00', 'total' => '600.00', 'first_due' => '2026-12-30'], $rows[1]);
    }

    public function test_dollar_payables_without_a_rate_are_left_out(): void
    {
        $this->payable($this->supplier('Fletes SRL'), '2026-12-30', '10', 'USD');

        $this->assertSame('0.00', app(SupplierCalendar::class)->value($this->period()));
    }

    public function test_the_cash_forecast_puts_each_amount_in_the_week_it_falls_due(): void
    {
        $ana = $this->customer('Ana');
        $agro = $this->supplier('Agro Import');
        $this->credit($ana, '2026-11-01', '2026-12-01', '400');   // Overdue: expected in week 1.
        $this->credit($ana, '2026-12-01', '2026-12-27', '1000');  // Day 7: week 1.
        $this->credit($ana, '2026-12-01', '2026-12-28', '600');   // Day 8: week 2.
        $this->credit($ana, '2026-12-01', '2027-01-17', '700');   // Day 28: week 4.
        $this->credit($ana, '2026-12-01', '2027-01-18', '9999');  // Day 29: after the forecast.
        $this->payable($agro, '2026-12-05', '500');               // Overdue: week 1.
        $this->payable($agro, '2027-01-03', '800');               // Day 14: week 2.

        $indicator = app(CashForecast::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('1400.00', $indicator->value($this->period())); // 2700 in, 1300 out, over the four weeks.
        $this->assertSame(['2026-12-21', '2026-12-27', '1400.00', '500.00', '900.00', '900.00'], array_values($rows[0]));
        $this->assertSame(['2026-12-28', '2027-01-03', '600.00', '800.00', '-200.00', '700.00'], array_values($rows[1]));
        $this->assertSame(['2027-01-04', '2027-01-10', '0.00', '0.00', '0.00', '700.00'], array_values($rows[2]));
        $this->assertSame(['2027-01-11', '2027-01-17', '700.00', '0.00', '700.00', '1400.00'], array_values($rows[3]));
    }

    public function test_another_project_does_not_see_these_figures(): void
    {
        $this->credit($this->customer('Ana'), '2026-11-01', '2026-12-01', '400');
        app(CurrentProject::class)->set(Project::factory()->create());

        $this->assertSame('0.00', app(ReceivablesAging::class)->value($this->period()));
        $this->assertSame('0.00', app(CashForecast::class)->detail($this->period())['rows'][0]['collections']);
    }
}
