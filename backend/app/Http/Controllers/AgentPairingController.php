<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Printing\PrintAgents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The one call a print agent makes without a token: trading its pairing code for one (ATB-13.13).
 * It is rate limited by address, and a wrong, used or expired code all get the same answer.
 */
class AgentPairingController extends Controller
{
    public function __invoke(Request $request, PrintAgents $agents): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        $paired = $agents->pair($data['code']);
        abort_if($paired === null, 422, __('printing.invalid_code'));

        $project = Project::query()->findOrFail($paired['agent']->project_id);

        return response()->json([
            'token' => $paired['token'],
            'alias' => $paired['agent']->alias,
            'project' => ['id' => $project->id, 'name' => $project->name],
        ]);
    }
}
