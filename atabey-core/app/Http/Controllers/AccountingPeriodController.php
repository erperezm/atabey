<?php

namespace App\Http\Controllers;

use App\Accounting\Periods;
use App\Models\AccountingPeriod;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Closing and reopening months of the books (ATB-16.6). Only the project admin, who answers for
 * them, does it (`accounts.manage`); `accounts.view` reads the closed months.
 */
class AccountingPeriodController extends Controller
{
    public function __construct(private readonly Periods $periods) {}

    /** The closed months, newest first. */
    public function index(Project $project): JsonResponse
    {
        return response()->json(['data' => AccountingPeriod::query()->orderByDesc('month')->get()->map(fn (AccountingPeriod $period): array => $this->present($period))->all()]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate(['month' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);

        return response()->json($this->present($this->periods->close($data['month'], $request->user()?->id)), 201);
    }

    public function destroy(Project $project, string $month): Response
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 && $this->periods->reopen($month), 404);

        return response()->noContent();
    }

    /**
     * @return array{month: string, closed_at: string}
     */
    private function present(AccountingPeriod $period): array
    {
        return ['month' => $period->month, 'closed_at' => $period->closed_at->toIso8601String()];
    }
}
