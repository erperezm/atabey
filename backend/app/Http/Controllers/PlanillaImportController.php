<?php

namespace App\Http\Controllers;

use App\Http\Requests\Import\PlanillaImportRequest;
use App\Import\PlanillaImporter;
use App\Models\Project;
use App\Projects\ProjectRole;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Imports the planilla of purchases and expenses (ATB-5.10). Only the project's admins do it,
 * since it creates catalog records and receives goods into stock. A simulation shows what would
 * happen and saves nothing.
 */
class PlanillaImportController extends Controller
{
    public function __invoke(PlanillaImportRequest $request, Project $project, PlanillaImporter $importer): JsonResponse
    {
        abort_unless($project->roleOf($request->user()) === ProjectRole::Admin, 403);

        try {
            $report = $importer->run(
                $project,
                $request->user(),
                $request->file('file')->getRealPath(),
                simulate: $request->boolean('simulate', true),
            );
        } catch (RuntimeException) {
            return response()->json(['message' => __('import.unreadable_file')], 422);
        }

        return response()->json($report->toArray());
    }
}
