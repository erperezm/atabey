<?php

namespace Tests\Feature\Printing;

use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use App\Printing\PrintAgents;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockLedger;
use Dompdf\Dompdf;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The print jobs API: queueing an invoice and what the agent does with it (ATB-13.14). */
class PrintJobTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->project = Project::factory()->create(['name' => 'Cibao Agro']);
        $general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        app(CurrentProject::class)->runAs($this->project, function () use ($general): void {
            $this->product->update(['sale_price' => '100.0000']);
            $batch = $this->batch($this->project, $this->product, now()->addMonths(6)->toDateString());
            app(StockLedger::class)->receive($batch, $general, '10');
        });
        $this->admin = User::factory()->create();
        app(Members::class)->add($this->project, $this->admin, ProjectRole::Admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{agent: PrintAgent, token: string} */
    private function pairedAgent(?Project $project = null, string $alias = 'Counter'): array
    {
        $project ??= $this->project;

        return app(CurrentProject::class)->runAs($project, function () use ($alias): array {
            $made = app(PrintAgents::class)->create($alias, null);
            $paired = app(PrintAgents::class)->pair($made['code']);
            $this->assertNotNull($paired);

            return ['agent' => $paired['agent'], 'token' => $paired['token']];
        });
    }

    private function sell(): int
    {
        $this->actingAs($this->admin, 'web');

        return (int) $this->postJson("/api/projects/{$this->project->id}/sales", [
            'idempotency_key' => 'print-key-'.uniqid(), 'payment_type' => 'cash',
            'lines' => [['product_id' => $this->product->id, 'quantity' => '1']],
        ])->assertCreated()->json('id');
    }

    private function queue(int $saleId, PrintAgent $agent): int
    {
        $this->actingAs($this->admin, 'web');

        return (int) $this->postJson("/api/projects/{$this->project->id}/sales/{$saleId}/print-jobs", ['print_agent_id' => $agent->id])
            ->assertCreated()->json('id');
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    private function forgetSession(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function test_an_invoice_is_queued_for_a_paired_agent(): void
    {
        $agent = $this->pairedAgent()['agent'];
        $saleId = $this->sell();

        $this->postJson("/api/projects/{$this->project->id}/sales/{$saleId}/print-jobs", ['print_agent_id' => $agent->id])
            ->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('attempts', 0);

        $this->getJson("/api/projects/{$this->project->id}/sales/{$saleId}/print-jobs")
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.print_agent_id', $agent->id);
    }

    public function test_an_unpaired_revoked_or_foreign_agent_is_refused(): void
    {
        $saleId = $this->sell();
        $made = app(CurrentProject::class)->runAs($this->project, fn () => app(PrintAgents::class)->create('Waiting', null)['agent']);
        $revoked = $this->pairedAgent(alias: 'Cut')['agent'];
        app(CurrentProject::class)->runAs($this->project, fn () => app(PrintAgents::class)->revoke($revoked));
        $other = Project::factory()->create();
        $foreign = $this->pairedAgent($other)['agent'];
        $url = "/api/projects/{$this->project->id}/sales/{$saleId}/print-jobs";

        foreach ([$made, $revoked, $foreign] as $agent) {
            $this->postJson($url, ['print_agent_id' => $agent->id])->assertStatus(422);
        }
        $this->postJson($url, [])->assertStatus(422);
        $this->assertSame(0, PrintJob::query()->withoutGlobalScopes()->count());
    }

    public function test_a_reader_cannot_queue_a_job(): void
    {
        $agent = $this->pairedAgent()['agent'];
        $saleId = $this->sell();
        $viewer = User::factory()->create();
        app(Members::class)->add($this->project, $viewer, ProjectRole::Viewer);
        $this->actingAs($viewer, 'web');

        $url = "/api/projects/{$this->project->id}/sales/{$saleId}/print-jobs";
        $this->postJson($url, ['print_agent_id' => $agent->id])->assertForbidden();
        $this->getJson($url)->assertOk();
    }

    public function test_the_agent_needs_a_valid_token(): void
    {
        $this->getJson('/api/agent/heartbeat')->assertUnauthorized();
        $this->getJson('/api/agent/heartbeat', $this->bearer('atp_nope'))->assertUnauthorized();
        $this->getJson('/api/agent/jobs/next', $this->bearer('whatever'))->assertUnauthorized();

        $made = $this->pairedAgent();
        app(CurrentProject::class)->runAs($this->project, fn () => app(PrintAgents::class)->revoke($made['agent']));
        $this->getJson('/api/agent/heartbeat', $this->bearer($made['token']))->assertUnauthorized();
    }

    public function test_the_heartbeat_records_that_the_agent_was_seen_without_filling_the_audit_log(): void
    {
        $made = $this->pairedAgent();
        Carbon::setTestNow('2026-12-09 09:05:00');
        $before = Activity::query()->count();

        $this->getJson('/api/agent/heartbeat', $this->bearer($made['token']))->assertOk()->assertJsonPath('alias', 'Counter');

        $this->assertSame('2026-12-09 09:05:00', $made['agent']->fresh()->last_seen_at?->toDateTimeString());
        $this->assertSame($before, Activity::query()->count());
    }

    public function test_the_agent_takes_the_oldest_job_once(): void
    {
        $made = $this->pairedAgent();
        $first = $this->queue($this->sell(), $made['agent']);
        $second = $this->queue($this->sell(), $made['agent']);
        $this->forgetSession();

        $this->getJson('/api/agent/jobs/next', $this->bearer($made['token']))
            ->assertOk()->assertJsonPath('id', $first)->assertJsonPath('reference', 'INV-000001')->assertJsonPath('attempts', 1);
        $this->getJson('/api/agent/jobs/next', $this->bearer($made['token']))->assertOk()->assertJsonPath('id', $second);
        $this->getJson('/api/agent/jobs/next', $this->bearer($made['token']))->assertNoContent();
    }

    public function test_an_agent_only_gets_its_own_jobs(): void
    {
        $mine = $this->pairedAgent(alias: 'Mine');
        $other = $this->pairedAgent(alias: 'Other');
        $job = $this->queue($this->sell(), $mine['agent']);
        $this->forgetSession();

        $this->getJson('/api/agent/jobs/next', $this->bearer($other['token']))->assertNoContent();
        $this->getJson("/api/agent/jobs/{$job}/pdf", $this->bearer($other['token']))->assertNotFound();
        $this->postJson("/api/agent/jobs/{$job}/printed", [], $this->bearer($other['token']))->assertNotFound();
    }

    public function test_an_agent_of_another_project_never_sees_this_projects_jobs(): void
    {
        $foreign = $this->pairedAgent(Project::factory()->create());
        $this->queue($this->sell(), $this->pairedAgent()['agent']);
        $this->forgetSession();

        $this->getJson('/api/agent/jobs/next', $this->bearer($foreign['token']))->assertNoContent();
    }

    public function test_the_agent_reports_printed_and_failed(): void
    {
        $made = $this->pairedAgent();
        $ok = $this->queue($this->sell(), $made['agent']);
        $bad = $this->queue($this->sell(), $made['agent']);
        $this->forgetSession();
        $this->getJson('/api/agent/jobs/next', $this->bearer($made['token']))->assertOk();
        $this->getJson('/api/agent/jobs/next', $this->bearer($made['token']))->assertOk();

        $this->postJson("/api/agent/jobs/{$ok}/printed", [], $this->bearer($made['token']))
            ->assertOk()->assertJsonPath('status', 'printed');
        $this->postJson("/api/agent/jobs/{$bad}/failed", ['error' => 'Out of paper'], $this->bearer($made['token']))
            // A failed attempt goes back to the queue (ATB-13.17).
            ->assertOk()->assertJsonPath('status', 'pending');
        $this->postJson("/api/agent/jobs/{$bad}/failed", [], $this->bearer($made['token']))->assertStatus(422);

        $okJob = PrintJob::query()->withoutGlobalScopes()->findOrFail($ok);
        $badJob = PrintJob::query()->withoutGlobalScopes()->findOrFail($bad);
        $this->assertNotNull($okJob->finished_at);
        $this->assertSame('Out of paper', $badJob->error);
    }

    public function test_a_job_not_taken_or_already_finished_cannot_be_reported(): void
    {
        $made = $this->pairedAgent();
        $job = $this->queue($this->sell(), $made['agent']);
        $this->forgetSession();

        // Still pending: the agent has not taken it.
        $this->postJson("/api/agent/jobs/{$job}/printed", [], $this->bearer($made['token']))->assertStatus(409);
        $this->getJson("/api/agent/jobs/{$job}/pdf", $this->bearer($made['token']))->assertStatus(409);

        $this->getJson('/api/agent/jobs/next', $this->bearer($made['token']))->assertOk();
        $this->postJson("/api/agent/jobs/{$job}/printed", [], $this->bearer($made['token']))->assertOk();
        $this->postJson("/api/agent/jobs/{$job}/printed", [], $this->bearer($made['token']))->assertStatus(409);
    }

    public function test_the_agent_downloads_the_pdf_of_a_job_it_took(): void
    {
        if (! class_exists(Dompdf::class)) {
            $this->markTestSkipped('dompdf is not installed here; CI installs it from composer.lock.');
        }
        $made = $this->pairedAgent();
        $job = $this->queue($this->sell(), $made['agent']);
        $this->forgetSession();
        $this->getJson('/api/agent/jobs/next', $this->bearer($made['token']))->assertOk();

        $response = $this->get("/api/agent/jobs/{$job}/pdf", $this->bearer($made['token']))->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_job_changes_reach_the_audit_log(): void
    {
        $made = $this->pairedAgent();
        $job = $this->queue($this->sell(), $made['agent']);
        $this->forgetSession();
        $this->getJson('/api/agent/jobs/next', $this->bearer($made['token']))->assertOk();

        $this->assertSame(2, Activity::query()->where('log_name', 'print_jobs')->where('subject_id', $job)->count());
    }
}
