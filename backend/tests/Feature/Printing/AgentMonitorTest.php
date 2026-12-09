<?php

namespace Tests\Feature\Printing;

use App\Mail\AgentOfflineMail;
use App\Models\PrintAgent;
use App\Models\Project;
use App\Models\User;
use App\Printing\AgentMonitor;
use App\Printing\PrintAgents;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Whether a print agent is online and the alert when it is not (ATB-13.15). */
class AgentMonitorTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    private PrintAgent $agent;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // A Wednesday morning.
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00', config('app.timezone')));
        Mail::fake();
        $this->project = Project::factory()->create(['name' => 'Cibao']);
        $this->admin = User::factory()->create();
        app(Members::class)->add($this->project, $this->admin, ProjectRole::Admin);
        $this->agent = app(CurrentProject::class)->runAs($this->project, function (): PrintAgent {
            $made = app(PrintAgents::class)->create('Counter', null);
            $paired = app(PrintAgents::class)->pair($made['code']);
            $this->assertNotNull($paired);

            return $paired['agent'];
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function seenMinutesAgo(float $minutes): void
    {
        $this->agent->forceFill(['last_seen_at' => Carbon::now()->subSeconds((int) ($minutes * 60))])->saveQuietly();
    }

    private function check(): int
    {
        return app(AgentMonitor::class)->check();
    }

    public function test_an_agent_is_online_for_fifteen_seconds_after_its_last_call(): void
    {
        $this->seenMinutesAgo(10 / 60);
        $this->assertTrue($this->agent->fresh()->isOnline());

        $this->seenMinutesAgo(20 / 60);
        $this->assertFalse($this->agent->fresh()->isOnline());
    }

    public function test_an_unpaired_or_revoked_agent_is_never_online(): void
    {
        $waiting = app(CurrentProject::class)->runAs($this->project, fn () => app(PrintAgents::class)->create('Waiting', null)['agent']);
        $this->assertFalse($waiting->isOnline());

        $this->seenMinutesAgo(0);
        app(CurrentProject::class)->runAs($this->project, fn () => app(PrintAgents::class)->revoke($this->agent));
        $this->assertFalse($this->agent->fresh()->isOnline());
    }

    public function test_the_list_shows_who_is_online(): void
    {
        $this->seenMinutesAgo(0);
        $this->actingAs($this->admin, 'web');

        $this->getJson("/api/projects/{$this->project->id}/print-agents")->assertOk()->assertJsonPath('0.online', true);

        Carbon::setTestNow(Carbon::now()->addMinute());
        $this->getJson("/api/projects/{$this->project->id}/print-agents")->assertOk()->assertJsonPath('0.online', false);
    }

    public function test_the_admins_hear_once_when_an_agent_is_offline_for_ten_minutes_(): void
    {
        $this->seenMinutesAgo(11);

        $this->assertSame(1, $this->check());
        Mail::assertSent(AgentOfflineMail::class, fn (AgentOfflineMail $mail) => $mail->hasTo($this->admin->email));
        $this->assertNotNull($this->agent->fresh()->offline_alerted_at);

        // The same outage is not reported again.
        $this->assertSame(0, $this->check());
        Mail::assertSent(AgentOfflineMail::class, 1);
    }

    public function test_nothing_is_sent_before_ten_minutes(): void
    {
        $this->seenMinutesAgo(9);

        $this->assertSame(0, $this->check());
        Mail::assertNothingSent();
    }

    public function test_the_alert_goes_out_at_any_hour_of_any_day(): void
    {
        foreach (['2026-12-09 03:00:00', '2026-12-09 22:30:00', '2026-12-13 10:00:00'] as $moment) { // Night, evening, a Sunday.
            Carbon::setTestNow(Carbon::parse($moment, config('app.timezone')));
            // A fresh outage each time: the monitor marked the agent in the database, so clear it there.
            DB::table('print_agents')->where('id', $this->agent->id)->update(['last_seen_at' => Carbon::now()->subMinutes(30), 'offline_alerted_at' => null]);

            $this->assertSame(1, app(AgentMonitor::class)->check(), $moment);
        }
        Mail::assertSent(AgentOfflineMail::class, 3);
    }

    public function test_a_new_outage_is_reported_after_the_agent_came_back(): void
    {
        $this->seenMinutesAgo(11);
        $this->check();

        $this->seenMinutesAgo(0);
        $this->check();
        $this->assertNull($this->agent->fresh()->offline_alerted_at);

        Carbon::setTestNow(Carbon::now()->addMinutes(12));
        $this->assertSame(1, $this->check());
        Mail::assertSent(AgentOfflineMail::class, 2);
    }

    public function test_unpaired_and_revoked_agents_are_not_reported(): void
    {
        app(CurrentProject::class)->runAs($this->project, fn () => app(PrintAgents::class)->create('Waiting', null));
        app(CurrentProject::class)->runAs($this->project, fn () => app(PrintAgents::class)->revoke($this->agent));

        $this->assertSame(0, $this->check());
    }

    public function test_only_active_admins_of_that_project_are_told_in_their_language(): void
    {
        $other = User::factory()->create();
        app(Members::class)->add($this->project, $other, ProjectRole::Operator);
        $gone = User::factory()->create(['is_active' => false]);
        app(Members::class)->add($this->project, $gone, ProjectRole::Admin);
        $this->admin->forceFill(['language' => 'es'])->save();
        $this->seenMinutesAgo(11);

        $this->check();

        Mail::assertSent(AgentOfflineMail::class, 1);
        Mail::assertSent(AgentOfflineMail::class, fn (AgentOfflineMail $mail) => str_contains($mail->envelope()->subject, 'Counter'));
    }

    public function test_the_alert_mark_stays_out_of_the_audit_log(): void
    {
        $this->seenMinutesAgo(11);
        $before = Activity::query()->count();

        $this->check();

        $this->assertSame($before, Activity::query()->count());
    }
}
