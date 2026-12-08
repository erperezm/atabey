<?php

namespace App\Http\Controllers;

use App\Http\Requests\Projects\ExchangeRateRequest;
use App\Models\Project;
use App\Money\DailyRates;
use Illuminate\Http\JsonResponse;

/**
 * The daily USD rate of a project (ATB-2.7). Every member can read it; only the project admin or
 * the platform admin sets it. While today's rate is missing nothing in USD can be saved, and the
 * `today` answer is what the banner of the app reads.
 */
class ExchangeRateController extends Controller
{
    public function __construct(private readonly DailyRates $rates) {}

    /** The most recent rates and the history of changes. */
    public function index(Project $project): JsonResponse
    {
        return response()->json([
            'today' => $this->todayAnswer(),
            'rates' => $this->rates->recent(),
            'changes' => $this->rates->changes(),
        ]);
    }

    public function today(): JsonResponse
    {
        return response()->json($this->todayAnswer());
    }

    public function update(ExchangeRateRequest $request, Project $project, string $date): JsonResponse
    {
        abort_unless(checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)), 404);

        $row = $this->rates->set($date, (string) $request->validated('rate'), $request->user());

        return response()->json([
            'date' => $row->rate_date->toDateString(),
            'rate' => $row->dop_per_usd,
            'today' => $this->todayAnswer(),
        ]);
    }

    /**
     * @return array{date: string, rate: string|null, missing: bool}
     */
    private function todayAnswer(): array
    {
        $rate = $this->rates->current();

        return ['date' => $this->rates->today(), 'rate' => $rate?->value(), 'missing' => $rate === null];
    }
}
