<?php

namespace App\Http\Controllers;

use App\Models\PrintAgent;
use App\Models\Project;
use App\Printing\AgentStatus;
use App\Printing\PrintAgents;
use App\Printing\PrintFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The print agents of a project (ATB-13.13): the admin pairs one, renames it and cuts it off. The
 * pairing code is in the answer that makes it and is never shown again (permission `printers.manage`).
 */
class PrintAgentController extends Controller
{
    public function __construct(private readonly PrintAgents $agents) {}

    public function index(Project $project): JsonResponse
    {
        return response()->json(PrintAgent::query()->orderBy('alias')->orderBy('id')->get()
            ->map(fn (PrintAgent $agent): array => $this->present($agent))->values());
    }

    /** Makes an agent and its one-time code. */
    public function store(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate(['alias' => ['required', 'string', 'max:60'], 'format' => ['nullable', Rule::enum(PrintFormat::class)]]);

        $made = $this->agents->create(trim($data['alias']), $request->user()?->id, PrintFormat::tryFrom((string) ($data['format'] ?? '')) ?? PrintFormat::Ticket);

        return response()->json($this->present($made['agent']) + ['pairing_code' => $made['code']], 201);
    }

    public function update(Request $request, Project $project, PrintAgent $printAgent): JsonResponse
    {
        $data = $request->validate(['alias' => ['required', 'string', 'max:60'], 'format' => ['nullable', Rule::enum(PrintFormat::class)]]);
        $printAgent->update(['alias' => trim($data['alias'])] + (isset($data['format']) ? ['format' => $data['format']] : []));

        return response()->json($this->present($printAgent->refresh()));
    }

    /** A new code for an agent that is not paired yet. */
    public function renewCode(Project $project, PrintAgent $printAgent): JsonResponse
    {
        abort_unless(in_array($printAgent->status(), [AgentStatus::Pending, AgentStatus::Expired], true), 409, __('printing.not_pairable'));

        $code = $this->agents->renewCode($printAgent);

        return response()->json($this->present($printAgent->refresh()) + ['pairing_code' => $code]);
    }

    /** Cuts the agent off; it cannot take jobs again and must be paired anew. */
    public function revoke(Project $project, PrintAgent $printAgent): JsonResponse
    {
        abort_if($printAgent->status() === AgentStatus::Revoked, 409, __('printing.already_revoked'));

        $this->agents->revoke($printAgent);

        return response()->json($this->present($printAgent->refresh()));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(PrintAgent $agent): array
    {
        return [
            'id' => $agent->id,
            'alias' => $agent->alias,
            'format' => $agent->format->value,
            'status' => $agent->status()->value,
            'pairing_expires_at' => $agent->status() === AgentStatus::Pending ? $agent->pairing_expires_at?->toIso8601String() : null,
            'paired_at' => $agent->paired_at?->toIso8601String(),
            'online' => $agent->isOnline(),
            'last_seen_at' => $agent->last_seen_at?->toIso8601String(),
            'revoked_at' => $agent->revoked_at?->toIso8601String(),
        ];
    }
}
