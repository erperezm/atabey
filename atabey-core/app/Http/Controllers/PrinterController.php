<?php

namespace App\Http\Controllers;

use App\Models\PrintAgent;
use App\Models\Project;
use App\Printing\AgentStatus;
use App\Printing\UserPrinter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The printers a seller can pick when invoicing, and the one they use by default (ATB-13.16).
 * Paired agents only, the ones online first; the default is per user and project.
 */
class PrinterController extends Controller
{
    public function __construct(private readonly UserPrinter $defaults) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $default = $this->defaults->for($project, $user);

        $printers = PrintAgent::query()->whereNotNull('token_hash')->whereNull('revoked_at')->orderBy('alias')->orderBy('id')->get()
            ->sortBy(fn (PrintAgent $agent): int => $agent->isOnline() ? 0 : 1)
            ->map(fn (PrintAgent $agent): array => [
                'id' => $agent->id,
                'alias' => $agent->alias,
                'format' => $agent->format->value,
                'online' => $agent->isOnline(),
                'is_default' => $default?->id === $agent->id,
            ]);

        return response()->json($printers->values());
    }

    /** Sets the default printer of the user in this project, or clears it with null. */
    public function setDefault(Request $request, Project $project): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $data = $request->validate(['print_agent_id' => ['present', 'nullable', 'integer']]);

        $agent = null;
        if ($data['print_agent_id'] !== null) {
            $agent = PrintAgent::query()->find($data['print_agent_id']);
            abort_if($agent === null || $agent->status() !== AgentStatus::Paired, 422, __('printing.agent_not_paired'));
        }
        $this->defaults->choose($project, $user, $agent);

        return response()->json(['print_agent_id' => $agent?->id]);
    }
}
