<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Stats\Dashboard;
use App\Stats\PeriodResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The dashboard of one statistics category for a period, with the period before it (ATB-14.2). The
 * category is checked against the user's `stats.<category>.view` permission, which an admin can
 * grant per member (ATB-14.1).
 */
class DashboardController extends Controller
{
    public function __construct(private readonly Dashboard $dashboard, private readonly PeriodResolver $periods) {}

    public function show(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(Dashboard::CATEGORIES)],
            'preset' => ['nullable', 'string'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        abort_unless($request->user()?->can("stats.{$data['category']}.view") === true, 403);

        $period = $this->periods->resolve($data['preset'] ?? 'this_month', $data['from'] ?? null, $data['to'] ?? null);

        return response()->json($this->dashboard->build($data['category'], $period));
    }
}
