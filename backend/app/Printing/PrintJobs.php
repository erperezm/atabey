<?php

namespace App\Printing;

use App\Mail\PrintJobProblemMail;
use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Numbering\DocumentType;
use App\Projects\CurrentProject;
use App\Projects\ProjectScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The life of a print job (ATB-13.14, ATB-13.17): a user queues an invoice for an agent, the agent
 * takes the oldest pending job (only one agent can take a job), downloads the PDF, and says whether
 * it printed. A job that fails is put back up to three times; one nobody takes in ten minutes
 * expires. When a job gives up, the person who sent it is told by email. Every change goes through a
 * saved model so the audit log sees it.
 */
class PrintJobs
{
    /** Times a failed job goes back to the queue before it gives up. */
    public const RETRIES = 3;

    /** Minutes a job can wait for its agent before it expires. */
    public const EXPIRES_AFTER_MINUTES = 10;

    /** Minutes an agent may hold a job without answering before the attempt counts as failed. */
    public const STUCK_AFTER_MINUTES = 5;

    /**
     * Queues the invoice for the agent. An invoice that was already printed goes out as a copy, and
     * the new job (with its flag) is in the audit log.
     */
    public function queue(Sale $sale, PrintAgent $agent, ?int $userId): PrintJob
    {
        $copy = PrintJob::query()->where('sale_id', $sale->id)->where('status', PrintJobStatus::Printed)->exists();
        $job = new PrintJob([
            'sale_id' => $sale->id, 'print_agent_id' => $agent->id, 'status' => PrintJobStatus::Pending,
            'attempts' => 0, 'format' => $agent->format, 'is_copy' => $copy, 'queued_at' => Carbon::now(),
        ]);
        $job->created_by = $userId;
        $job->save();

        return $job;
    }

    /** Takes the agent's oldest pending job, or null when there is none. The row is locked while it is taken. */
    public function claimNext(PrintAgent $agent): ?PrintJob
    {
        return DB::transaction(function () use ($agent): ?PrintJob {
            $job = PrintJob::query()->where('print_agent_id', $agent->id)
                ->where('status', PrintJobStatus::Pending)->orderBy('id')->lockForUpdate()->first();
            if ($job === null) {
                return null;
            }
            $job->status = PrintJobStatus::Printing;
            $job->attempts++;
            $job->claimed_at = Carbon::now();
            $job->save();

            return $job;
        });
    }

    /** Says the job was printed. */
    public function printed(PrintJob $job): void
    {
        $job->status = PrintJobStatus::Printed;
        $job->finished_at = Carbon::now();
        $job->error = null;
        $job->save();
    }

    /** Says the attempt failed, and why: the job goes back to the queue, or gives up after the last retry. */
    public function failed(PrintJob $job, string $error): void
    {
        $job->error = mb_substr($error, 0, 255);
        if ($job->attempts <= self::RETRIES) {
            $job->status = PrintJobStatus::Pending;
            $job->queued_at = Carbon::now();
            $job->save();

            return;
        }
        $job->status = PrintJobStatus::Failed;
        $job->finished_at = Carbon::now();
        $job->save();
        $this->tellSender($job, 'failed');
    }

    /**
     * What the scheduler does every minute: jobs nobody took in time expire, and jobs an agent took
     * and never answered count as a failed attempt. Returns how many jobs it changed.
     */
    public function sweep(?Carbon $now = null): int
    {
        $now ??= Carbon::now();
        $changed = 0;

        $stale = PrintJob::query()->withoutGlobalScope(ProjectScope::class)->where('status', PrintJobStatus::Pending)
            ->where('queued_at', '<=', $now->copy()->subMinutes(self::EXPIRES_AFTER_MINUTES))->get();
        foreach ($stale as $job) {
            $this->inProject($job, function () use ($job, $now): void {
                $job->status = PrintJobStatus::Expired;
                $job->finished_at = $now;
                $job->save();
                $this->tellSender($job, 'expired');
            });
            $changed++;
        }

        $stuck = PrintJob::query()->withoutGlobalScope(ProjectScope::class)->where('status', PrintJobStatus::Printing)
            ->where('claimed_at', '<=', $now->copy()->subMinutes(self::STUCK_AFTER_MINUTES))->get();
        foreach ($stuck as $job) {
            $this->inProject($job, fn () => $this->failed($job, __('printing.agent_silent')));
            $changed++;
        }

        return $changed;
    }

    /** @param \Closure(): void $work */
    private function inProject(PrintJob $job, \Closure $work): void
    {
        $project = Project::query()->find($job->project_id);
        if ($project !== null) {
            app(CurrentProject::class)->runAs($project, $work);
        }
    }

    /** Emails the person who sent the invoice, in their language. */
    private function tellSender(PrintJob $job, string $reason): void
    {
        $user = $job->created_by === null ? null : User::query()->where('is_active', true)->find($job->created_by);
        $sale = Sale::query()->find($job->sale_id);
        $agent = PrintAgent::query()->find($job->print_agent_id);
        if ($user === null || $sale === null || $agent === null) {
            return;
        }
        $previous = App::getLocale();
        try {
            App::setLocale($user->language ?? config('atabey.locales')[0]);
            Mail::to($user->email)->send(new PrintJobProblemMail(
                $reason, DocumentType::Invoice->reference((int) $sale->number), $agent->alias, $job->error,
            ));
        } catch (Throwable $e) {
            report($e);
        } finally {
            App::setLocale($previous);
        }
    }
}
