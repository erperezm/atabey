<?php

namespace App\Http\Controllers;

use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Project;
use App\Models\Sale;
use App\Printing\AgentStatus;
use App\Printing\PrintJobs;
use App\Printing\UserPrinter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sending an invoice to a print agent and seeing how it went (ATB-13.14). */
class PrintJobController extends Controller
{
    public function __construct(private readonly PrintJobs $jobs, private readonly UserPrinter $defaults) {}

    public function index(Project $project, Sale $sale): JsonResponse
    {
        return response()->json(PrintJob::query()->where('sale_id', $sale->id)->orderByDesc('id')->get()
            ->map(fn (PrintJob $job): array => $this->present($job))->values());
    }

    public function store(Request $request, Project $project, Sale $sale): JsonResponse
    {
        $data = $request->validate(['print_agent_id' => ['nullable', 'integer']]);
        // Without a choice the invoice goes to the user's default printer.
        $user = $request->user();
        $agent = isset($data['print_agent_id'])
            ? PrintAgent::query()->find($data['print_agent_id'])
            : ($user === null ? null : $this->defaults->for($project, $user));
        abort_if($agent === null || $agent->status() !== AgentStatus::Paired, 422, __('printing.agent_not_paired'));

        return response()->json($this->present($this->jobs->queue($sale, $agent, $request->user()?->id)), 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(PrintJob $job): array
    {
        return [
            'id' => $job->id,
            'sale_id' => $job->sale_id,
            'print_agent_id' => $job->print_agent_id,
            'format' => $job->format->value,
            'is_copy' => $job->is_copy,
            'status' => $job->status->value,
            'attempts' => $job->attempts,
            'error' => $job->error,
            'created_at' => $job->created_at?->toIso8601String(),
            'finished_at' => $job->finished_at?->toIso8601String(),
        ];
    }
}
