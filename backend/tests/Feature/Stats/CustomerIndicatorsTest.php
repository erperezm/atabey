<?php

namespace Tests\Feature\Stats;

use App\Models\Customer;
use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stats\Indicators\CustomerAbc;
use App\Stats\Indicators\CustomerConcentration;
use App\Stats\Indicators\CustomersAtRisk;
use App\Stats\Indicators\CustomerTicket;
use App\Stats\Period;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The customer indicators of the dashboard (ATB-14.4), on known data. Today is 2026-12-20, the period the 30 days up to it. */
class CustomerIndicatorsTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private User $seller;

    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));
        $this->project = Project::factory()->create();
        $general = $this->generalLocation($this->project);
        $this->warehouseId = $general->warehouse_id;
        $this->seller = User::factory()->create();
        app(Members::class)->add($this->project, $this->seller, ProjectRole::Operator);
        app(CurrentProject::class)->set($this->project);
    }

    private int $warehouseId;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function period(string $from = '2026-11-21', string $to = '2026-12-20'): Period
    {
        return new Period(Carbon::parse($from)->startOfDay(), Carbon::parse($to)->startOfDay());
    }

    private function customer(string $name): Customer
    {
        return Customer::query()->create(['document_type' => 'cedula', 'document_number' => (string) (40000000000 + ++$this->number), 'name' => $name, 'preferred_channels' => [], 'credit_days' => 0]);
    }

    private function sale(?Customer $customer, string $day, string $total, string $profit, bool $voided = false): void
    {
        $sale = Sale::query()->create([
            'number' => ++$this->number, 'idempotency_key' => "k{$this->number}", 'customer_id' => $customer?->id, 'seller_id' => $this->seller->id,
            'warehouse_id' => $this->warehouseId, 'sold_on' => $day, 'payment_type' => 'cash',
            'subtotal' => $total, 'discount_total' => '0', 'itbis_total' => '0', 'total' => $total, 'cost_total' => '0', 'profit_total' => $profit,
        ]);
        if ($voided) {
            $sale->forceFill(['voided_at' => now(), 'void_reason' => 'test'])->save();
        }
    }

    public function test_customers_are_classified_by_profit_not_by_sales(): void
    {
        $big = $this->customer('Big sales, thin profit');
        $star = $this->customer('Star');
        $minor = $this->customer('Minor');
        $this->sale($big, '2026-12-01', '100000', '100');
        $this->sale($star, '2026-12-02', '5000', '700');
        $this->sale($star, '2026-12-03', '5000', '100'); // Star: 800 of 1000.
        $this->sale($minor, '2026-12-04', '300', '100');
        $this->sale($big, '2026-12-05', '999', '999', true); // Voided.
        $this->sale(null, '2026-12-05', '999', '999');       // Counter sale.

        $indicator = app(CustomerAbc::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame(['Star', 'Big sales, thin profit', 'Minor'], array_column($rows, 'customer'));
        $this->assertSame(['A', 'B', 'B'], array_column($rows, 'class')); // Starts at 0, 80 and 90 of the profit.
        $this->assertSame('1', $indicator->value($this->period()));
    }

    public function test_a_customer_is_at_risk_when_the_wait_passes_their_usual_gap(): void
    {
        $late = $this->customer('Late');
        $regular = $this->customer('Regular');
        $few = $this->customer('Few');
        foreach (['2026-10-01', '2026-10-11', '2026-10-21'] as $day) { // Every 10 days; last on 10-21: 60 days ago.
            $this->sale($late, $day, '100', '10');
        }
        foreach (['2026-11-30', '2026-12-10', '2026-12-18'] as $day) { // Every 9 days; last 2 days ago.
            $this->sale($regular, $day, '100', '10');
        }
        $this->sale($few, '2026-06-01', '100', '10'); // Too little history to know what is usual.
        $this->sale($few, '2026-06-02', '100', '10');
        $this->sale($late, '2026-12-25', '100', '10'); // After the end of the period.

        $indicator = app(CustomersAtRisk::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('1', $indicator->value($this->period()));
        $this->assertSame(['customer' => 'Late', 'last_purchase' => '2026-10-21', 'days_without' => '60', 'usual_gap' => '10.0'], $rows[0]);
    }

    public function test_the_average_ticket_and_the_days_between_purchases(): void
    {
        $a = $this->customer('A');
        $b = $this->customer('B');
        $this->sale($a, '2026-12-01', '100', '10');
        $this->sale($a, '2026-12-10', '300', '10');
        $this->sale($a, '2026-12-11', '200', '10');
        $this->sale($a, '2026-12-12', '200', '10'); // A: 4 sales, 800.
        $this->sale($b, '2026-12-05', '1200', '10'); // B: 1 sale of 1200. Together 2000 over 5 sales.

        $indicator = app(CustomerTicket::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('400.00', $indicator->value($this->period()));
        $this->assertSame(['customer' => 'B', 'purchases' => '1', 'total' => '1200.00', 'ticket' => '1200.00', 'every_days' => '30.0'], $rows[0]);
        $this->assertSame('200.00', $rows[1]['ticket']);
        $this->assertSame('7.5', $rows[1]['every_days']);
        $this->assertSame('0.00', app(CustomerTicket::class)->value($this->period('2026-01-01', '2026-01-31')));
    }

    public function test_concentration_is_the_share_of_the_profit_of_the_top_five(): void
    {
        foreach ([400, 200, 100, 100, 100, 60, 40] as $i => $profit) { // 1000 in all; the top five make 900.
            $this->sale($this->customer("C{$i}"), '2026-12-10', '1000', (string) $profit);
        }

        $indicator = app(CustomerConcentration::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('90.00', $indicator->value($this->period()));
        $this->assertCount(5, $rows);
        $this->assertSame('40.00', $rows[0]['share']);
        $this->assertSame('0.00', app(CustomerConcentration::class)->value($this->period('2026-01-01', '2026-01-31')));
    }

    public function test_another_project_does_not_see_these_customers(): void
    {
        $this->sale($this->customer('Mine'), '2026-12-10', '1000', '100');
        app(CurrentProject::class)->set(Project::factory()->create());

        $this->assertSame([], app(CustomerAbc::class)->detail($this->period())['rows']);
    }
}
