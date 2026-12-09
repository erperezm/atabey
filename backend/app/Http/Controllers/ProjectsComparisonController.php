<?php

namespace App\Http\Controllers;

use App\Reports\ProjectsComparison;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Compares the projects the user may see reports of (ATB-12.4). It is not tied to one project. */
class ProjectsComparisonController extends Controller
{
    public function __invoke(Request $request, ProjectsComparison $report): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return response()->json(['data' => $report->for($request->user(), $data['from'] ?? null, $data['to'] ?? null)]);
    }
}
