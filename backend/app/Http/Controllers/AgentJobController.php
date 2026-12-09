<?php

namespace App\Http\Controllers;

use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Numbering\DocumentType;
use App\Printing\PrintJobs;
use App\Printing\PrintJobStatus;
use App\Sales\InvoicePdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What a print agent calls with its token (ATB-13.14): say it is alive, take the next job, download
 * its PDF and report the result. A job of another agent or project answers 404.
 */
class AgentJobController extends Controller
{
    public function __construct(private readonly PrintJobs $jobs) {}

    /** The agent is alive; the call itself is what is recorded. */
    public function heartbeat(Request $request): JsonResponse
    {
        return response()->json(['alias' => $this->agent($request)->alias]);
    }

    /** Takes the oldest pending job, or answers 204 when there is nothing to print. */
    public function next(Request $request): JsonResponse|Response
    {
        $job = $this->jobs->claimNext($this->agent($request));
        if ($job === null) {
            return response()->noContent();
        }
        $job->load('sale');

        return response()->json([
            'id' => $job->id,
            'reference' => DocumentType::Invoice->reference((int) $job->sale->number),
            'attempts' => $job->attempts,
        ]);
    }

    /** The invoice as a PDF, for a job the agent has taken. */
    public function pdf(Request $request, InvoicePdf $pdf, int $job): Response
    {
        $job = $this->taken($request, $job);
        $sale = $job->sale()->with(['project', 'customer', 'lines.product', 'lines.packaging'])->firstOrFail();

        return response($pdf->render($sale, $job->format, $job->is_copy), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.DocumentType::Invoice->reference((int) $sale->number).'.pdf"',
        ]);
    }

    public function printed(Request $request, int $job): JsonResponse
    {
        $job = $this->taken($request, $job);
        $this->jobs->printed($job);

        return response()->json(['id' => $job->id, 'status' => $job->status->value]);
    }

    public function failed(Request $request, int $job): JsonResponse
    {
        $data = $request->validate(['error' => ['required', 'string', 'max:255']]);
        $job = $this->taken($request, $job);
        $this->jobs->failed($job, $data['error']);

        return response()->json(['id' => $job->id, 'status' => $job->status->value]);
    }

    private function agent(Request $request): PrintAgent
    {
        $agent = $request->attributes->get('agent');
        abort_unless($agent instanceof PrintAgent, 401);

        return $agent;
    }

    /** The agent's own job that it has taken and not finished: 404 for any other, 409 for one not taken. */
    private function taken(Request $request, int $id): PrintJob
    {
        $job = PrintJob::query()->where('print_agent_id', $this->agent($request)->id)->findOrFail($id);
        abort_unless($job->status === PrintJobStatus::Printing, 409, __('printing.job_not_taken'));

        return $job;
    }
}
