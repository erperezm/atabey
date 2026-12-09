<?php

namespace Tests\Feature\Stats;

use App\Models\Project;
use App\Models\User;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Projects\StatsAccess;
use App\Stats\Indicator;
use App\Stats\Period;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** An indicator that answers one number per day of the period, so the dashboard can be checked without real data. */
class DaysIndicator implements Indicator
{
    public function key(): string
    {
        return 'days';
    }

    public function format(): string
    {
        return 'number';
    }

    public function higherIsBetter(): ?bool
    {
        return true;
    }

    public function value(Period $period): string
    {
        // 10 per day, but nothing at all before the 10th of December: the "previous" value can be zero.
        return $period->to->lt(Carbon::parse('2026-12-10')) ? '0' : (string) ($period->days() * 10);
    }
}

/** The dashboard: categories, periods, the comparison with the period before, and who may see what (ATB-14.2). */
class DashboardTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));
        config(['stats.indicators.sales' => [DaysIndicator::class]]);
        $this->project = Project::factory()->create();
        $this->actingAs($this->member(ProjectRole::Viewer), 'web');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function member(ProjectRole $role): User
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);

        return $user;
    }

    /**
     * @param  array<string, string>  $query
     * @return TestResponse<Response>
     */
    private function dashboard(array $query): TestResponse
    {
        return $this->getJson("/api/projects/{$this->project->id}/dashboard?".http_build_query($query));
    }

    public function test_a_category_comes_with_its_indicators_and_the_period_before(): void
    {
        $this->dashboard(['category' => 'sales', 'preset' => 'last_7_days'])->assertOk()
            ->assertJsonPath('category', 'sales')
            ->assertJsonPath('period', ['from' => '2026-12-14', 'to' => '2026-12-20', 'days' => 7])
            ->assertJsonPath('previous', ['from' => '2026-12-07', 'to' => '2026-12-13', 'days' => 7])
            ->assertJsonPath('indicators.0.key', 'days')
            ->assertJsonPath('indicators.0.format', 'number')
            ->assertJsonPath('indicators.0.value', '70')
            ->assertJsonPath('indicators.0.previous', '70')
            ->assertJsonPath('indicators.0.change', '0.0');
    }

    public function test_the_change_is_a_percentage_and_null_when_there_was_nothing_before(): void
    {
        // A longer period before: 2026-11-21 to 2026-12-03 ends before the 10th, so it was zero.
        $this->dashboard(['category' => 'sales', 'preset' => 'custom', 'from' => '2026-12-04', 'to' => '2026-12-16'])->assertOk()
            ->assertJsonPath('indicators.0.previous', '0')
            ->assertJsonPath('indicators.0.change', null);
    }

    public function test_a_category_without_indicators_is_empty(): void
    {
        config(['stats.indicators.purchases' => []]);
        $this->dashboard(['category' => 'purchases'])->assertOk()->assertJsonPath('indicators', []);
    }

    public function test_every_preset_is_a_period_ending_today_except_last_month(): void
    {
        $expected = [
            'today' => ['2026-12-20', '2026-12-20'],
            'last_7_days' => ['2026-12-14', '2026-12-20'],
            'last_30_days' => ['2026-11-21', '2026-12-20'],
            'this_month' => ['2026-12-01', '2026-12-20'],
            'last_month' => ['2026-11-01', '2026-11-30'],
            'this_quarter' => ['2026-10-01', '2026-12-20'],
            'this_year' => ['2026-01-01', '2026-12-20'],
        ];
        foreach ($expected as $preset => [$from, $to]) {
            $this->dashboard(['category' => 'sales', 'preset' => $preset])->assertOk()
                ->assertJsonPath('period.from', $from)->assertJsonPath('period.to', $to);
        }
    }

    public function test_the_default_period_is_this_month(): void
    {
        $this->dashboard(['category' => 'sales'])->assertOk()->assertJsonPath('period.from', '2026-12-01');
    }

    public function test_the_previous_period_of_last_month_is_the_month_before(): void
    {
        $this->dashboard(['category' => 'sales', 'preset' => 'last_month'])->assertOk()
            ->assertJsonPath('previous', ['from' => '2026-10-02', 'to' => '2026-10-31', 'days' => 30]);
    }

    public function test_a_custom_period_never_runs_past_today(): void
    {
        $this->dashboard(['category' => 'sales', 'preset' => 'custom', 'from' => '2026-12-18', 'to' => '2027-01-31'])->assertOk()
            ->assertJsonPath('period.to', '2026-12-20');
    }

    public function test_bad_periods_are_refused(): void
    {
        $this->dashboard(['category' => 'sales', 'preset' => 'forever'])->assertStatus(422)->assertJsonValidationErrors('preset');
        $this->dashboard(['category' => 'sales', 'preset' => 'custom'])->assertStatus(422)->assertJsonValidationErrors('from');
        $this->dashboard(['category' => 'sales', 'preset' => 'custom', 'from' => '2026-12-10', 'to' => '2026-12-01'])->assertStatus(422);
        $this->dashboard(['category' => 'sales', 'preset' => 'custom', 'from' => '2027-01-01', 'to' => '2027-01-10'])->assertStatus(422);
        $this->dashboard(['category' => 'sales', 'preset' => 'custom', 'from' => '2025-01-01', 'to' => '2026-12-20'])->assertStatus(422)->assertJsonValidationErrors('to');
        $this->dashboard(['category' => 'nothing'])->assertStatus(422)->assertJsonValidationErrors('category');
    }

    public function test_finance_needs_the_admin_role_or_a_grant(): void
    {
        $this->dashboard(['category' => 'finance'])->assertForbidden();
        $this->dashboard(['category' => 'sales'])->assertOk();

        $viewer = $this->member(ProjectRole::Viewer);
        app(StatsAccess::class)->set($this->project, $viewer, ['stats.finance.view'], null);
        $this->actingAs($viewer, 'web');
        $this->dashboard(['category' => 'finance'])->assertOk();

        $admin = $this->member(ProjectRole::Admin);
        $this->actingAs($admin, 'web');
        $this->dashboard(['category' => 'finance'])->assertOk();
    }

    public function test_a_stranger_is_refused(): void
    {
        $this->actingAs(User::factory()->create(), 'web');

        $this->dashboard(['category' => 'sales'])->assertForbidden();
    }
}
