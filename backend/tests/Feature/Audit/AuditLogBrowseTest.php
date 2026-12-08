<?php

namespace Tests\Feature\Audit;

use App\Models\DailyRate;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Browsing and filtering the audit log (ATB-9.4). */
class AuditLogBrowseTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    private User $ana;

    private User $bea;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-08 10:00:00', 'America/Santo_Domingo'));
        $this->project = Project::factory()->create();
        $this->ana = User::factory()->create(['name' => 'Ana']);
        $this->bea = User::factory()->create(['name' => 'Bea']);
        app(Members::class)->add($this->project, $this->ana, ProjectRole::Admin);
        app(Members::class)->add($this->project, $this->bea, ProjectRole::Operator);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, string|int> $query */
    private function url(string $suffix = '', array $query = []): string
    {
        return "/api/projects/{$this->project->id}/audit-log{$suffix}".($query === [] ? '' : '?'.http_build_query($query));
    }

    private function rate(User $by, string $date, string $value): DailyRate
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($by, 'web');

        return app(CurrentProject::class)->runAs($this->project, fn () => DailyRate::query()->create(['rate_date' => $date, 'dop_per_usd' => $value]));
    }

    /**
     * @param  array<string, string|int>  $query
     * @return TestResponse<Response>
     */
    private function read(string $suffix = '', array $query = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $this->actingAs($this->ana, 'web')->getJson($this->url($suffix, $query));
    }

    public function test_the_admin_reads_the_log_newest_first_with_who_what_and_values(): void
    {
        $rate = $this->rate($this->bea, '2026-12-08', '58');
        app(CurrentProject::class)->runAs($this->project, fn () => $rate->update(['dop_per_usd' => '60']));

        $response = $this->read()->assertOk();

        $first = $response->json('data.0');
        $this->assertSame('updated', $first['action']);
        $this->assertSame('Bea', $first['user']['name']);
        $this->assertSame('exchange_rates', $first['module']);
        $this->assertSame(['type' => 'daily_rate', 'id' => $rate->id], $first['subject']);
        $this->assertEquals(60, $first['new']['dop_per_usd']);
        $this->assertEquals(58, $first['old']['dop_per_usd']);
        $this->assertGreaterThan($response->json('data.1.id'), $first['id']);
        $this->assertSame(1, $response->json('meta.current_page'));
    }

    public function test_it_filters_by_user_module_and_action(): void
    {
        $this->rate($this->bea, '2026-12-08', '58');
        $this->rate($this->ana, '2026-12-07', '57');

        $byBea = $this->read('', ['user' => $this->bea->id, 'module' => 'exchange_rates'])->json('data');
        $this->assertCount(1, $byBea);
        $this->assertSame('Bea', $byBea[0]['user']['name']);

        $members = $this->read('', ['module' => 'members'])->json('data');
        $this->assertNotEmpty($members);
        $this->assertSame(['member_added'], array_values(array_unique(array_column($members, 'action'))));

        $this->assertSame([], $this->read('', ['action' => 'deleted'])->json('data'));
    }

    public function test_it_filters_by_date_in_the_time_zone_of_the_business(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 23:30:00', 'America/Santo_Domingo'));
        $this->rate($this->ana, '2026-12-05', '57');
        Carbon::setTestNow(Carbon::parse('2026-12-07 08:00:00', 'America/Santo_Domingo'));
        $this->rate($this->ana, '2026-12-07', '58');

        $onThe5th = $this->read('', ['module' => 'exchange_rates', 'from' => '2026-12-05', 'to' => '2026-12-05'])->json('data');
        $this->assertCount(1, $onThe5th, 'a late evening entry stays on its own day');

        $both = $this->read('', ['module' => 'exchange_rates', 'from' => '2026-12-05', 'to' => '2026-12-07'])->json('data');
        $this->assertCount(2, $both);

        $this->assertSame([], $this->read('', ['module' => 'exchange_rates', 'from' => '2026-12-08'])->json('data'));
    }

    public function test_it_shows_the_history_of_one_record(): void
    {
        $rate = $this->rate($this->ana, '2026-12-08', '58');
        $other = $this->rate($this->ana, '2026-12-07', '57');
        app(CurrentProject::class)->runAs($this->project, fn () => $rate->update(['dop_per_usd' => '59']));

        $history = $this->read('', ['subject_type' => 'daily_rate', 'subject_id' => $rate->id])->json('data');

        $this->assertSame(['updated', 'created'], array_column($history, 'action'));
        $this->assertNotContains($other->id, array_column(array_column($history, 'subject'), 'id'));
    }

    public function test_it_is_paginated(): void
    {
        foreach (range(1, 5) as $day) {
            $this->rate($this->ana, "2026-11-0{$day}", (string) (50 + $day));
        }

        $page = $this->read('', ['per_page' => 2, 'module' => 'exchange_rates'])->assertOk();

        $this->assertCount(2, $page->json('data'));
        $this->assertSame(5, $page->json('meta.total'));
        $this->assertSame(3, $page->json('meta.last_page'));
    }

    public function test_the_options_list_the_people_modules_and_actions_that_exist(): void
    {
        $this->rate($this->bea, '2026-12-08', '58');

        $options = $this->read('/options')->assertOk()->json();

        $this->assertContains('Bea', array_column($options['users'], 'name'));
        $this->assertContains('exchange_rates', $options['modules']);
        $this->assertContains('created', $options['actions']);
    }

    public function test_only_the_admin_may_read_it(): void
    {
        foreach ([ProjectRole::Operator, ProjectRole::Viewer] as $role) {
            $user = User::factory()->create();
            app(Members::class)->add($this->project, $user, $role);
            $this->app['auth']->forgetGuards();
            $this->flushSession();

            $this->actingAs($user, 'web')->getJson($this->url())->assertForbidden();
            $this->getJson($this->url('/options'))->assertForbidden();
        }
    }

    public function test_it_shows_only_this_projects_entries(): void
    {
        $other = Project::factory()->create();
        app(CurrentProject::class)->runAs($other, fn () => DailyRate::query()->create(['rate_date' => '2026-12-08', 'dop_per_usd' => '99']));

        $data = $this->read('', ['module' => 'exchange_rates'])->json('data');

        $this->assertSame([], $data);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($this->ana, 'web')->getJson("/api/projects/{$other->id}/audit-log")->assertForbidden();
    }

    public function test_bad_filters_are_refused(): void
    {
        $this->read('', ['subject_type' => 'bogus', 'subject_id' => 1])->assertUnprocessable();
        $this->read('', ['subject_type' => 'daily_rate'])->assertUnprocessable();
        $this->read('', ['from' => 'yesterday'])->assertUnprocessable();
        $this->read('', ['from' => '2026-12-08', 'to' => '2026-12-01'])->assertUnprocessable();
        $this->read('', ['per_page' => 1000])->assertUnprocessable();
    }

    public function test_the_log_cannot_be_written_through_the_api(): void
    {
        foreach (['postJson', 'putJson', 'patchJson', 'deleteJson'] as $method) {
            $this->app['auth']->forgetGuards();
            $this->flushSession();
            $this->actingAs($this->ana, 'web')->{$method}($this->url())->assertStatus(405);
        }
    }
}
