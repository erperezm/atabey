<?php

namespace Tests\Feature\Printing;

use App\Mail\PrintJobProblemMail;
use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Printing\PrintAgents;
use App\Printing\PrintFormat;
use App\Printing\PrintJobs;
use App\Printing\PrintJobStatus;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Sales\InvoicePdf;
use App\Stock\StockLedger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Expiry, retries and reprints of print jobs (ATB-13.17). */
class PrintJobLifecycleTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private User $seller;

    private PrintAgent $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 09:00:00');
        Mail::fake();
        $this->project = Project::factory()->create(['name' => 'Cibao Agro']);
        $general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        app(CurrentProject::class)->runAs($this->project, function () use ($general): void {
            $this->product->update(['sale_price' => '100.0000']);
            $batch = $this->batch($this->project, $this->product, now()->addMonths(6)->toDateString());
            app(StockLedger::class)->receive($batch, $general, '10');
            $made = app(PrintAgents::class)->create('Counter', null);
            $paired = app(PrintAgents::class)->pair($made['code']);
            $this->assertNotNull($paired);
            $this->agent = $paired['agent'];
        });
        $this->seller = User::factory()->create();
        app(Members::class)->add($this->project, $this->seller, ProjectRole::Operator);
        $this->actingAs($this->seller, 'web');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function queue(): PrintJob
    {
        $saleId = (int) $this->postJson("/api/projects/{$this->project->id}/sales", [
            'idempotency_key' => 'life-key-'.uniqid(), 'payment_type' => 'cash',
            'lines' => [['product_id' => $this->product->id, 'quantity' => '1']],
        ])->assertCreated()->json('id');
        $jobId = (int) $this->postJson("/api/projects/{$this->project->id}/sales/{$saleId}/print-jobs", ['print_agent_id' => $this->agent->id])
            ->assertCreated()->json('id');

        return $this->job($jobId);
    }

    private function job(int $id): PrintJob
    {
        return PrintJob::query()->withoutGlobalScopes()->findOrFail($id);
    }

    private function take(): ?PrintJob
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => app(PrintJobs::class)->claimNext($this->agent));
    }

    private function sweep(): int
    {
        return app(PrintJobs::class)->sweep();
    }

    public function test_a_job_nobody_takes_in_ten_minutes_expires_and_the_seller_is_told(): void
    {
        $job = $this->queue();

        Carbon::setTestNow(Carbon::now()->addMinutes(9));
        $this->assertSame(0, $this->sweep());
        $this->assertSame(PrintJobStatus::Pending, $this->job($job->id)->status);

        Carbon::setTestNow(Carbon::now()->addMinutes(1));
        $this->assertSame(1, $this->sweep());
        $this->assertSame(PrintJobStatus::Expired, $this->job($job->id)->status);
        Mail::assertSent(PrintJobProblemMail::class, fn (PrintJobProblemMail $mail) => $mail->hasTo($this->seller->email));
        // An expired job is not taken any more.
        $this->assertNull($this->take());
    }

    public function test_a_failed_attempt_goes_back_to_the_queue_three_times_then_gives_up(): void
    {
        $job = $this->queue();

        foreach ([1, 2, 3] as $attempt) {
            $taken = $this->take();
            $this->assertSame($job->id, $taken?->id);
            $this->assertSame($attempt, $taken->attempts);
            app(CurrentProject::class)->runAs($this->project, fn () => app(PrintJobs::class)->failed($taken, 'Out of paper'));
            $this->assertSame(PrintJobStatus::Pending, $this->job($job->id)->status);
        }

        $last = $this->take();
        $this->assertSame(4, $last->attempts);
        app(CurrentProject::class)->runAs($this->project, fn () => app(PrintJobs::class)->failed($last, 'Out of paper'));

        $done = $this->job($job->id);
        $this->assertSame(PrintJobStatus::Failed, $done->status);
        $this->assertSame('Out of paper', $done->error);
        $this->assertNotNull($done->finished_at);
        Mail::assertSent(PrintJobProblemMail::class, 1);
        $this->assertNull($this->take());
    }

    public function test_a_retry_waits_ten_minutes_again(): void
    {
        $job = $this->queue();
        Carbon::setTestNow(Carbon::now()->addMinutes(8));
        $taken = $this->take();
        app(CurrentProject::class)->runAs($this->project, fn () => app(PrintJobs::class)->failed($taken, 'Jam'));

        Carbon::setTestNow(Carbon::now()->addMinutes(5));
        $this->assertSame(0, $this->sweep());
        $this->assertSame(PrintJobStatus::Pending, $this->job($job->id)->status);
    }

    public function test_a_job_an_agent_took_and_never_answered_counts_as_a_failed_attempt(): void
    {
        $job = $this->queue();
        $this->take();

        Carbon::setTestNow(Carbon::now()->addMinutes(4));
        $this->assertSame(0, $this->sweep());
        Carbon::setTestNow(Carbon::now()->addMinutes(1));
        $this->assertSame(1, $this->sweep());

        $again = $this->job($job->id);
        $this->assertSame(PrintJobStatus::Pending, $again->status);
        $this->assertSame(1, $again->attempts);
        $this->assertNotNull($again->error);
    }

    public function test_the_first_print_is_not_a_copy_and_a_reprint_of_a_printed_invoice_is_(): void
    {
        $first = $this->queue();
        $this->assertFalse($first->is_copy);
        $taken = $this->take();
        app(CurrentProject::class)->runAs($this->project, fn () => app(PrintJobs::class)->printed($taken));

        $reprint = $this->postJson("/api/projects/{$this->project->id}/sales/{$first->sale_id}/print-jobs", ['print_agent_id' => $this->agent->id])
            ->assertCreated()->assertJsonPath('is_copy', true);

        $this->assertTrue($this->job((int) $reprint->json('id'))->is_copy);
        $log = Activity::query()->where('log_name', 'print_jobs')->where('subject_id', $reprint->json('id'))->first();
        $this->assertNotNull($log);
        $this->assertTrue((bool) $log->attribute_changes['attributes']['is_copy']);
    }

    public function test_an_invoice_that_never_printed_is_not_marked_as_a_copy_when_sent_again(): void
    {
        $first = $this->queue();
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        $this->sweep();

        $this->postJson("/api/projects/{$this->project->id}/sales/{$first->sale_id}/print-jobs", ['print_agent_id' => $this->agent->id])
            ->assertCreated()->assertJsonPath('is_copy', false);
    }

    public function test_the_page_of_a_copy_says_so(): void
    {
        $job = $this->queue();
        $sale = Sale::query()->findOrFail($job->sale_id);

        $this->assertStringContainsString('COPY', app(InvoicePdf::class)->html($sale, PrintFormat::Ticket, true));
        $this->assertStringContainsString('COPY', app(InvoicePdf::class)->html($sale, PrintFormat::Letter, true));
        $this->assertStringNotContainsString('COPY', app(InvoicePdf::class)->html($sale, PrintFormat::Ticket));
    }
}
