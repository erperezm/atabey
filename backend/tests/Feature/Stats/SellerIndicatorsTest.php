<?php

namespace Tests\Feature\Stats;

use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stats\Indicators\SellerDiscounts;
use App\Stats\Indicators\SellerOverdue;
use App\Stats\Indicators\SellerProfit;
use App\Stats\Period;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The seller indicators of the dashboard (ATB-14.5), on known data. Today is 2026-12-20, the period the 30 days up to it. */
class SellerIndicatorsTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private User $ana;

    private User $beto;

    private int $warehouseId;

    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));
        $this->project = Project::factory()->create();
        $this->warehouseId = $this->generalLocation($this->project)->warehouse_id;
        $this->ana = User::factory()->create(['name' => 'Ana']);
        $this->beto = User::factory()->create(['name' => 'Beto']);
        foreach ([$this->ana, $this->beto] as $user) {
            app(Members::class)->add($this->project, $user, ProjectRole::Operator);
        }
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

    /**
     * @param  array<string, mixed>  $extra
     */
    private function sale(User $seller, string $day, string $subtotal, string $profit, string $discount = '0', array $extra = []): Sale
    {
        $sale = Sale::query()->create([
            'number' => ++$this->number, 'idempotency_key' => "k{$this->number}", 'seller_id' => $seller->id,
            'warehouse_id' => $this->warehouseId, 'sold_on' => $day, 'payment_type' => 'cash',
            'subtotal' => $subtotal, 'discount_total' => $discount, 'itbis_total' => '0', 'total' => $subtotal, 'cost_total' => '0', 'profit_total' => $profit,
        ] + $extra);
        if (isset($extra['amount_paid'])) {
            $sale->forceFill(['amount_paid' => $extra['amount_paid']])->save();
        }
        if (isset($extra['voided'])) {
            $sale->forceFill(['voided_at' => now(), 'void_reason' => 'test'])->save();
        }

        return $sale;
    }

    public function test_profit_per_seller_comes_with_the_period_before(): void
    {
        $this->sale($this->ana, '2026-12-01', '1000', '300');
        $this->sale($this->ana, '2026-12-02', '1000', '100');   // Ana: 400 now.
        $this->sale($this->ana, '2026-11-10', '1000', '200');   // Ana: 200 before (period 10-22 to 11-20).
        $this->sale($this->beto, '2026-12-03', '1000', '150');  // Beto: 150, nothing before.
        $this->sale($this->beto, '2026-12-04', '1000', '999', '0', ['voided' => true]);

        $indicator = app(SellerProfit::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('550.00', $indicator->value($this->period()));
        $this->assertSame(['seller' => 'Ana', 'sales' => '2', 'profit' => '400.00', 'previous_profit' => '200.00', 'change' => '100.0'], $rows[0]);
        $this->assertSame(['Beto', '1', '150.00', '0.00', null], [$rows[1]['seller'], $rows[1]['sales'], $rows[1]['profit'], $rows[1]['previous_profit'], $rows[1]['change']]);
    }

    public function test_discounts_are_a_percent_of_the_list_price_and_cost_margin_points(): void
    {
        // Ana: subtotal 900 after 100 discount (list 1000), profit 200: margin 22.22%, without the discount 300/1000 = 30%.
        $this->sale($this->ana, '2026-12-01', '900', '200', '100');
        // Beto gave none; he is not listed but counts in the average: list 1000.
        $this->sale($this->beto, '2026-12-02', '1000', '300');

        $indicator = app(SellerDiscounts::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('5.00', $indicator->value($this->period())); // 100 of 2000.
        $this->assertCount(1, $rows);
        $this->assertSame(['seller' => 'Ana', 'discount' => '100.00', 'average_discount' => '10.00', 'margin' => '22.22', 'margin_lost' => '7.78'], $rows[0]);
    }

    public function test_overdue_receivables_are_what_is_still_owed_after_the_due_date(): void
    {
        $this->sale($this->ana, '2026-10-01', '1000', '100', '0', ['payment_type' => 'credit', 'due_date' => '2026-11-01']);                       // Overdue, owes 1000.
        $this->sale($this->ana, '2026-10-05', '500', '50', '0', ['payment_type' => 'credit', 'due_date' => '2026-11-05', 'amount_paid' => '200']); // Owes 300.
        $this->sale($this->ana, '2026-10-06', '500', '50', '0', ['payment_type' => 'credit', 'due_date' => '2026-11-06', 'amount_paid' => '500']); // Paid.
        $this->sale($this->beto, '2026-12-10', '800', '80', '0', ['payment_type' => 'credit', 'due_date' => '2027-01-10']);                       // Not due yet.
        $this->sale($this->beto, '2026-09-01', '400', '40', '0', ['payment_type' => 'credit', 'due_date' => '2026-10-01', 'voided' => true]);     // Voided.

        $indicator = app(SellerOverdue::class);
        $rows = $indicator->detail($this->period())['rows'];

        $this->assertSame('1300.00', $indicator->value($this->period()));
        $this->assertSame([['seller' => 'Ana', 'invoices' => '2', 'amount' => '1300.00', 'oldest_due' => '2026-11-01']], $rows);
    }

    public function test_nothing_sold_gives_zeros(): void
    {
        $this->assertSame('0.00', app(SellerProfit::class)->value($this->period()));
        $this->assertSame('0.00', app(SellerDiscounts::class)->value($this->period()));
        $this->assertSame('0.00', app(SellerOverdue::class)->value($this->period()));
    }

    public function test_another_project_does_not_see_these_sales(): void
    {
        $this->sale($this->ana, '2026-12-01', '1000', '300');
        app(CurrentProject::class)->set(Project::factory()->create());

        $this->assertSame([], app(SellerProfit::class)->detail($this->period())['rows']);
    }
}
