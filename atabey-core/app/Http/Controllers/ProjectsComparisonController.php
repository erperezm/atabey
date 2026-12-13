<?php

namespace App\Http\Controllers;

use App\Export\TableExporter;
use App\Reports\ProjectsComparison;
use App\Reports\ReportTables;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Compares the projects the user may see reports of (ATB-12.4). It is not tied to one project. */
class ProjectsComparisonController extends Controller
{
    public function __construct(private readonly TableExporter $exporter) {}

    public function __invoke(Request $request, ProjectsComparison $report): JsonResponse|Response
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['nullable', Rule::in(TableExporter::FORMATS)],
        ]);

        $rows = $report->for($request->user(), $data['from'] ?? null, $data['to'] ?? null);
        if (isset($data['format'])) {
            return $this->exporter->download(ReportTables::projectsComparison($rows, $data['from'] ?? null, $data['to'] ?? null), $data['format']);
        }

        return response()->json(['data' => $rows]);
    }
}
