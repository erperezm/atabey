<?php

namespace Tests\Feature\Stats;

use App\Mail\WeeklyAlertsMail;
use App\Models\Project;
use App\Models\User;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stats\AlertRules;
use App\Stats\Indicator;
use App\Stats\Period;
use App\Stats\WeeklySummary;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** An indicator that is always a problem: it reports 5 products to reorder. */
class AlwaysInAlert implements Indicator
{
    public function key(): string
    {
        return 'days_of_cover';
    }

    public function format(): string
    {
        return 'number';
    }

    public function higherIsBetter(): ?bool
    {
        return false;
    }

    public function value(Period $period): string
    {
        return '5';
    }
}

/** The red alerts of the dashboard and their weekly email (ATB-14.8). */
class WeeklySummaryTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-14 07:00:00', config('app.timezone'))); // A Monday.
        Mail::fake();
        config(['stats.indicators' => ['sales' => [], 'purchases' => [], 'inventory' => [AlwaysInAlert::class], 'finance' => []]]);
        $this->project = Project::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function member(ProjectRole $role, ?string $language = null, bool $active = true): User
    {
        $user = User::factory()->create(['language' => $language, 'is_active' => $active]);
        app(Members::class)->add($this->project, $user, $role);

        return $user;
    }

    public function test_a_value_is_an_alert_above_or_below_its_threshold(): void
    {
        $rules = app(AlertRules::class);

        $this->assertTrue($rules->raised('products_below_margin', '1'));
        $this->assertFalse($rules->raised('products_below_margin', '0'));
        $this->assertTrue($rules->raised('net_profit', '-0.01'));
        $this->assertFalse($rules->raised('net_profit', '0'));
        $this->assertTrue($rules->raised('customer_concentration', '60.01'));
        $this->assertFalse($rules->raised('customer_concentration', '60'));
        $this->assertTrue($rules->raised('purchase_vs_expected', '-5.01'));
        $this->assertFalse($rules->raised('product_abc', '999'), 'An indicator without a rule never alerts.');
    }

    public function test_every_indicator_with_a_rule_has_its_name_and_what_to_do_in_both_languages(): void
    {
        foreach (['en', 'es'] as $locale) {
            foreach (array_keys(config('stats.alerts')) as $key) {
                $this->assertNotSame("stats.indicators.{$key}", trans("stats.indicators.{$key}", [], $locale));
                $this->assertNotSame("stats.actions.{$key}", trans("stats.actions.{$key}", [], $locale));
            }
        }
    }

    public function test_the_dashboard_marks_the_cards_in_alert(): void
    {
        $this->actingAs($this->member(ProjectRole::Admin), 'web');

        $this->getJson("/api/projects/{$this->project->id}/dashboard?category=inventory")->assertOk()
            ->assertJsonPath('indicators.0.alert', true);
    }

    public function test_active_admins_get_the_alerts_each_in_their_language(): void
    {
        $english = $this->member(ProjectRole::Admin, 'en');
        $spanish = $this->member(ProjectRole::Admin, 'es');
        $this->member(ProjectRole::Operator);
        $this->member(ProjectRole::Admin, 'en', false);

        $sent = app(WeeklySummary::class)->send();

        $this->assertSame(2, $sent);
        Mail::assertSent(WeeklyAlertsMail::class, 2);
        Mail::assertSent(WeeklyAlertsMail::class, fn (WeeklyAlertsMail $mail) => $mail->hasTo($english->email)
            && str_contains($mail->render(), 'Products to reorder') && str_contains($mail->render(), '2026-12-13'));
        Mail::assertSent(WeeklyAlertsMail::class, fn (WeeklyAlertsMail $mail) => $mail->hasTo($spanish->email));
    }

    public function test_nothing_is_sent_when_there_is_no_alert_or_the_project_is_archived(): void
    {
        $this->member(ProjectRole::Admin);
        config(['stats.indicators.inventory' => []]);

        $this->assertSame(0, app(WeeklySummary::class)->send());

        config(['stats.indicators.inventory' => [AlwaysInAlert::class]]);
        $this->project->forceFill(['archived_at' => now()])->save();
        $this->assertSame(0, app(WeeklySummary::class)->send());
        Mail::assertNothingSent();
    }

    public function test_it_is_scheduled_for_monday_morning(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => $event->description === 'weekly-alert-summary');

        $this->assertNotNull($event);
        $this->assertSame('0 7 * * 1', $event->expression);
    }
}
