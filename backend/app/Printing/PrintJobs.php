<?php

namespace App\Printing;

use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Sale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The life of a print job (ATB-13.14): a user queues an invoice for an agent, the agent takes the
 * oldest pending job (only one agent can take a job), downloads the PDF, and says whether it
 * printed. Every change goes through a saved model so the audit log sees it.
 */
class PrintJobs
{
    /** Queues the invoice for the agent. */
    public function queue(Sale $sale, PrintAgent $agent, ?int $userId): PrintJob
    {
        $job = new PrintJob(['sale_id' => $sale->id, 'print_agent_id' => $agent->id, 'status' => PrintJobStatus::Pending, 'attempts' => 0, 'format' => $agent->format]);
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

    /** Says the job could not be printed, and why. */
    public function failed(PrintJob $job, string $error): void
    {
        $job->status = PrintJobStatus::Failed;
        $job->finished_at = Carbon::now();
        $job->error = mb_substr($error, 0, 255);
        $job->save();
    }
}
