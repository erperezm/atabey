<?php

namespace App\Http\Controllers;

use App\Http\Requests\Projects\ProjectSettingsRequest;
use App\Models\Project;
use Illuminate\Http\JsonResponse;

/**
 * The defaults of a project (ATB-2.6): profit method and percentage, ITBIS, proration method and
 * expiry warning. Every member can read them (prices and documents use them); only the project
 * admin or the platform admin changes them.
 */
class ProjectSettingsController extends Controller
{
    public function show(Project $project): JsonResponse
    {
        return response()->json($this->present($project));
    }

    public function update(ProjectSettingsRequest $request, Project $project): JsonResponse
    {
        $project->forceFill($request->validated())->save();

        return response()->json($this->present($project->refresh()));
    }

    /**
     * @return array{profit_method: string, profit_percent: string, itbis_rate: string, prices_include_itbis: bool, proration_method: string, expiry_warning_days: int}
     */
    private function present(Project $project): array
    {
        return [
            'profit_method' => $project->profit_method->value,
            'profit_percent' => $project->profit_percent,
            'itbis_rate' => $project->itbis_rate,
            'prices_include_itbis' => $project->prices_include_itbis,
            'proration_method' => $project->proration_method->value,
            'expiry_warning_days' => $project->expiry_warning_days,
        ];
    }
}
