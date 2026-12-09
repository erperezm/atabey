<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reports\InventoryValuationRequest;
use App\Http\Requests\Reports\ProductProfitabilityRequest;
use App\Http\Requests\Reports\PurchaseProfitabilityRequest;
use App\Models\Project;
use App\Reports\InventoryValuation;
use App\Reports\ProductProfitability;
use App\Reports\PurchaseProfitability;
use App\Reports\SalesByPeriod;
use App\Stats\PeriodResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Reports for admins (ATB-12.x). They show costs, so they need `reports.view` (see routes/api.php).
 */
class ReportController extends Controller
{
    /** What each purchase (batch or container) invested, sold, earned, left in stock and lost (ATB-12.1). */
    public function purchaseProfitability(PurchaseProfitabilityRequest $request, Project $project, PurchaseProfitability $report): JsonResponse
    {
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;
        $purchase = $request->filled('purchase_id') ? $request->integer('purchase_id') : null;

        return response()->json(['data' => $report->between($from, $to, $purchase)]);
    }

    /** Stock with its cost per warehouse, product, batch and location, in transit included (ATB-12.2). */
    public function inventoryValuation(InventoryValuationRequest $request, Project $project, InventoryValuation $report): JsonResponse
    {
        return response()->json($report->for(
            $request->filled('warehouse_id') ? $request->integer('warehouse_id') : null,
            $request->filled('product_id') ? $request->integer('product_id') : null,
        ));
    }

    /** What each product sold and earned in a period (ATB-12.3). */
    public function productProfitability(ProductProfitabilityRequest $request, Project $project, ProductProfitability $report): JsonResponse
    {
        return response()->json(['data' => $report->between(
            $request->filled('from') ? $request->string('from')->toString() : null,
            $request->filled('to') ? $request->string('to')->toString() : null,
            $request->filled('category_id') ? $request->integer('category_id') : null,
        )]);
    }

    /** Sales, cost and profit by day, week, month or year, with the period before it (ATB-12.5). */
    public function salesByPeriod(Request $request, Project $project, SalesByPeriod $report, PeriodResolver $periods): JsonResponse
    {
        $data = $request->validate([
            'granularity' => ['sometimes', Rule::in(SalesByPeriod::GRANULARITIES)],
            'preset' => ['nullable', 'string'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json($report->for(
            $periods->resolve($data['preset'] ?? 'this_month', $data['from'] ?? null, $data['to'] ?? null),
            $data['granularity'] ?? 'day',
        ));
    }
}
