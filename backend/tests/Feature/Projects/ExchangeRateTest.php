<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\User;
use App\Money\DailyRates;
use App\Money\ExchangeRate;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The daily USD rate: who sets it, history, and the lock on USD while it is missing (ATB-2.7). */
class ExchangeRateTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-08 10:00:00', 'America/Santo_Domingo'));
        $this->project = Project::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(ProjectRole $role, ?Project $project = null): User
    {
        $user = User::factory()->create();
        app(Members::class)->add($project ?? $this->project, $user, $role);

        return $user;
    }

    private function url(string $suffix = '', ?Project $project = null): string
    {
        return '/api/projects/'.($project ?? $this->project)->id.'/exchange-rates'.$suffix;
    }

    public function test_the_admin_sets_todays_rate_and_it_is_recorded_with_their_name(): void
    {
        $admin = $this->user(ProjectRole::Admin);
        $admin->forceFill(['name' => 'Ana'])->save();

        $this->actingAs($admin, 'web')->putJson($this->url('/2026-12-08'), ['rate' => '59.25'])
            ->assertOk()
            ->assertJsonPath('rate', '59.250000')
            ->assertJsonPath('today.missing', false);

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('rates.0.date', '2026-12-08')
            ->assertJsonPath('rates.0.set_by', 'Ana')
            ->assertJsonPath('changes.0.old_rate', null)
            ->assertJsonPath('changes.0.new_rate', '59.250000')
            ->assertJsonPath('changes.0.changed_by', 'Ana');
    }

    public function test_changing_a_rate_keeps_the_old_value_in_the_history(): void
    {
        $admin = $this->user(ProjectRole::Admin);

        $this->actingAs($admin, 'web')->putJson($this->url('/2026-12-08'), ['rate' => 58])->assertOk();
        $this->putJson($this->url('/2026-12-08'), ['rate' => 59.5])->assertOk();

        $changes = $this->getJson($this->url())->json('changes');
        $this->assertCount(2, $changes);
        $this->assertSame('58.000000', $changes[0]['old_rate']);
        $this->assertSame('59.500000', $changes[0]['new_rate']);
    }

    public function test_setting_the_same_value_again_records_nothing(): void
    {
        $admin = $this->user(ProjectRole::Admin);

        $this->actingAs($admin, 'web')->putJson($this->url('/2026-12-08'), ['rate' => 58])->assertOk();
        $this->putJson($this->url('/2026-12-08'), ['rate' => '58.000000'])->assertOk();

        $this->assertCount(1, $this->getJson($this->url())->json('changes'));
    }

    public function test_a_past_day_can_be_corrected_but_a_future_day_cannot(): void
    {
        $admin = $this->user(ProjectRole::Admin);

        $this->actingAs($admin, 'web')->putJson($this->url('/2026-12-01'), ['rate' => 57])->assertOk();
        $this->putJson($this->url('/2026-12-09'), ['rate' => 57])
            ->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_the_platform_admin_sets_it_without_being_a_member(): void
    {
        $this->actingAs(User::factory()->platformAdmin()->create(), 'web')
            ->putJson($this->url('/2026-12-08'), ['rate' => 60])->assertOk();
    }

    public function test_operators_and_viewers_cannot_set_it_but_can_read_it(): void
    {
        foreach ([ProjectRole::Operator, ProjectRole::Viewer] as $role) {
            $this->app['auth']->forgetGuards();
            $this->flushSession();
            $user = $this->user($role);

            $this->actingAs($user, 'web')->putJson($this->url('/2026-12-08'), ['rate' => 60])->assertForbidden();
            $this->getJson($this->url('/today'))->assertOk();
            $this->getJson($this->url())->assertOk();
        }
    }

    public function test_invalid_rates_and_dates_are_refused(): void
    {
        $admin = $this->user(ProjectRole::Admin);

        $this->actingAs($admin, 'web');
        foreach (['0', '-3', 'abc', '', '1000000'] as $bad) {
            $this->putJson($this->url('/2026-12-08'), ['rate' => $bad])
                ->assertUnprocessable()->assertJsonValidationErrors('rate');
        }
        $this->putJson($this->url('/2026-02-31'), ['rate' => 58])->assertNotFound();
        $this->putJson($this->url('/not-a-date'), ['rate' => 58])->assertNotFound();
    }

    public function test_today_reports_when_the_rate_is_missing(): void
    {
        $viewer = $this->user(ProjectRole::Viewer);

        $this->actingAs($viewer, 'web')->getJson($this->url('/today'))
            ->assertOk()->assertExactJson(['date' => '2026-12-08', 'rate' => null, 'missing' => true]);
    }

    public function test_yesterdays_rate_does_not_count_as_todays(): void
    {
        $admin = $this->user(ProjectRole::Admin);

        $this->actingAs($admin, 'web')->putJson($this->url('/2026-12-07'), ['rate' => 58])->assertOk();

        $this->getJson($this->url('/today'))->assertJsonPath('missing', true);
    }

    public function test_rates_are_per_project(): void
    {
        $other = Project::factory()->create();
        $admin = $this->user(ProjectRole::Admin);
        $outsider = $this->user(ProjectRole::Admin, $other);

        $this->actingAs($admin, 'web')->putJson($this->url('/2026-12-08'), ['rate' => 58])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($outsider, 'web')->getJson($this->url('/today', $other))->assertJsonPath('missing', true);
        $this->getJson($this->url('/today'))->assertForbidden();
    }

    public function test_usd_documents_are_blocked_until_todays_rate_exists(): void
    {
        $rates = app(DailyRates::class);

        app(CurrentProject::class)->runAs($this->project, function () use ($rates): void {
            $this->assertTrue($rates->isMissingToday());
            try {
                $rates->requireToday();
                $this->fail('A USD document must not be saved without today\'s rate.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('exchange_rate', $e->errors());
            }

            $rates->set('2026-12-08', '58.5', null);

            $this->assertFalse($rates->isMissingToday());
            $this->assertInstanceOf(ExchangeRate::class, $rates->requireToday());
            $this->assertSame('58.500000', $rates->requireToday()->value());
        });
    }

    public function test_changing_a_past_rate_leaves_a_copy_taken_earlier_untouched(): void
    {
        $rates = app(DailyRates::class);

        app(CurrentProject::class)->runAs($this->project, function () use ($rates): void {
            $rates->set('2026-12-08', '58', null);
            $stored = $rates->requireToday()->value(); // what a document would keep

            $rates->set('2026-12-08', '60', null);

            $this->assertSame('58.000000', $stored);
            $this->assertSame('60.000000', $rates->requireToday()->value());
        });
    }
}
