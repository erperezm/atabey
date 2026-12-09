<?php

namespace Tests\Feature\Printing;

use App\Models\PrintAgent;
use App\Models\Project;
use App\Models\User;
use App\Printing\PrintAgents;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Pairing print agents with a project and cutting them off (ATB-13.13). */
class PrintAgentTest extends TestCase
{
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->project = Project::factory()->create(['name' => 'Cibao']);
        $this->actingAs($this->userAs(ProjectRole::Admin), 'web');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function userAs(ProjectRole $role): User
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);

        return $user;
    }

    private function url(string $path = ''): string
    {
        return "/api/projects/{$this->project->id}/print-agents{$path}";
    }

    /** @return array{id: int, code: string} */
    private function makeAgent(string $alias = 'Counter 1'): array
    {
        $response = $this->postJson($this->url(), ['alias' => $alias])->assertCreated();

        return ['id' => (int) $response->json('id'), 'code' => (string) $response->json('pairing_code')];
    }

    public function test_the_admin_makes_an_agent_and_gets_a_one_time_code(): void
    {
        $this->postJson($this->url(), ['alias' => 'Counter 1'])->assertCreated()
            ->assertJsonPath('alias', 'Counter 1')->assertJsonPath('status', 'pending')
            ->assertJsonPath('pairing_expires_at', Carbon::now()->addMinutes(15)->toIso8601String())
            ->assertJson(fn ($json) => $json->where('pairing_code', fn (string $code) => strlen($code) === 10)->etc());

        // The code is never shown again.
        $this->getJson($this->url())->assertOk()->assertJsonMissingPath('0.pairing_code');
    }

    public function test_only_hashes_are_stored(): void
    {
        $made = $this->makeAgent();
        $agent = app(CurrentProject::class)->runAs($this->project, fn () => PrintAgent::query()->findOrFail($made['id']));

        $this->assertNotSame($made['code'], $agent->pairing_code_hash);
        $this->assertSame(hash('sha256', $made['code']), $agent->pairing_code_hash);
    }

    public function test_an_agent_trades_the_code_for_a_token_once(): void
    {
        $made = $this->makeAgent();

        $response = $this->postJson('/api/agent/pair', ['code' => strtolower($made['code'])])->assertOk()
            ->assertJsonPath('alias', 'Counter 1')->assertJsonPath('project.name', 'Cibao');
        $token = (string) $response->json('token');
        $this->assertStringStartsWith('atp_', $token);

        // The token finds the agent; the code is spent.
        $this->assertSame($made['id'], app(PrintAgents::class)->byToken($token)?->id);
        $this->postJson('/api/agent/pair', ['code' => $made['code']])->assertUnprocessable();
        $this->getJson($this->url())->assertJsonPath('0.status', 'paired');
    }

    public function test_a_wrong_or_expired_code_is_refused(): void
    {
        $made = $this->makeAgent();

        $this->postJson('/api/agent/pair', ['code' => 'WRONGCODE1'])->assertUnprocessable();

        Carbon::setTestNow(Carbon::now()->addMinutes(16));
        $this->postJson('/api/agent/pair', ['code' => $made['code']])->assertUnprocessable();
        $this->getJson($this->url())->assertJsonPath('0.status', 'expired');
    }

    public function test_an_expired_agent_gets_a_new_code_but_a_paired_one_does_not(): void
    {
        $made = $this->makeAgent();
        Carbon::setTestNow(Carbon::now()->addMinutes(16));

        $code = (string) $this->postJson($this->url("/{$made['id']}/code"))->assertOk()->assertJsonPath('status', 'pending')->json('pairing_code');
        $this->assertNotSame($made['code'], $code);
        $this->postJson('/api/agent/pair', ['code' => $code])->assertOk();

        $this->postJson($this->url("/{$made['id']}/code"))->assertStatus(409);
    }

    public function test_the_alias_can_be_changed(): void
    {
        $made = $this->makeAgent();

        $this->patchJson($this->url("/{$made['id']}"), ['alias' => 'Warehouse'])->assertOk()->assertJsonPath('alias', 'Warehouse');
        $this->patchJson($this->url("/{$made['id']}"), ['alias' => ''])->assertJsonValidationErrors('alias');
    }

    public function test_revoking_cuts_the_token_off_for_good(): void
    {
        $made = $this->makeAgent();
        $token = (string) $this->postJson('/api/agent/pair', ['code' => $made['code']])->json('token');

        $this->postJson($this->url("/{$made['id']}/revoke"))->assertOk()->assertJsonPath('status', 'revoked');

        $this->assertNull(app(PrintAgents::class)->byToken($token));
        $this->postJson($this->url("/{$made['id']}/revoke"))->assertStatus(409);
        $this->postJson($this->url("/{$made['id']}/code"))->assertStatus(409);
    }

    public function test_pairing_and_revoking_go_to_the_audit_log_without_secrets(): void
    {
        $made = $this->makeAgent();
        $this->postJson('/api/agent/pair', ['code' => $made['code']])->assertOk();
        $this->postJson($this->url("/{$made['id']}/revoke"))->assertOk();

        $log = Activity::query()->where('log_name', 'print_agents')->get();
        $this->assertGreaterThanOrEqual(3, $log->count()); // made, paired, revoked
        $this->assertStringNotContainsString('hash', (string) $log->toJson());
        $this->assertStringContainsString('revoked_at', (string) $log->toJson());
    }

    public function test_only_the_admin_manages_agents(): void
    {
        $this->actingAs($this->userAs(ProjectRole::Operator), 'web');

        $this->getJson($this->url())->assertForbidden();
        $this->postJson($this->url(), ['alias' => 'x'])->assertForbidden();
    }

    public function test_agents_stay_in_their_project_and_need_a_session(): void
    {
        $made = $this->makeAgent();
        $other = Project::factory()->create();

        $this->getJson("/api/projects/{$other->id}/print-agents")->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson($this->url())->assertUnauthorized();
        $this->postJson($this->url("/{$made['id']}/revoke"))->assertUnauthorized();
    }

    public function test_the_pairing_endpoint_needs_a_code(): void
    {
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/agent/pair')->assertJsonValidationErrors('code');
    }
}
