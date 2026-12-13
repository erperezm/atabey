<?php

namespace App\Http\Controllers;

use App\Export\TableExporter;
use App\Http\Requests\Reports\InventoryValuationRequest;
use App\Http\Requests\Reports\ProductProfitabilityRequest;
use App\Http\Requests\Reports\PurchaseProfitabilityRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Project;
use App\Models\Warehouse;
use App\Reports\InventoryValuation;
use App\Reports\ProductProfitability;
use App\Reports\PurchaseProfitability;
use App\Reports\ReportTables;
use App\Reports\SalesByPeriod;
use App\Stats\PeriodResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reports for admins (ATB-12.x). They show costs, so they need `reports.view` (see routes/api.php).
 * Every report can also be downloaded as Excel or PDF with the same filters: add `format=xlsx` or
 * `format=pdf` to the query (ATB-12.7).
 */
class ReportController extends Controller
{
    public function __construct(private readonly TableExporter $exporter) {}

    /** What each purchase (batch or container) invested, sold, earned, left in stock and lost (ATB-12.1). */
    public function purchaseProfitability(PurchaseProfitabilityRequest $request, Project $project, PurchaseProfitability $report): JsonResponse|Response
    {
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;
        $purchase = $request->filled('purchase_id') ? $request->integer('purchase_id') : null;
        $rows = $report->between($from, $to, $purchase);

        if ($format = $this->format($request)) {
            return $this->exporter->download(ReportTables::purchaseProfitability($rows, $from, $to), $format);
        }

        return response()->json(['data' => $rows]);
    }

    /** Stock with its cost per warehouse, product, batch and location, in transit included (ATB-12.2). */
    public function inventoryValuation(InventoryValuationRequest $request, Project $project, InventoryValuation $report): JsonResponse|Response
    {
        $warehouseId = $request->filled('warehouse_id') ? $request->integer('warehouse_id') : null;
        $productId = $request->filled('product_id') ? $request->integer('product_id') : null;
        $data = $report->for($warehouseId, $productId);

        if ($format = $this->format($request)) {
            return $this->exporter->download(ReportTables::inventoryValuation(
                $data,
                $warehouseId === null ? null : Warehouse::query()->find($warehouseId)?->name,
                $productId === null ? null : Product::query()->find($productId)?->name,
            ), $format);
        }

        return response()->json($data);
    }

    /** What each product sold and earned in a period (ATB-12.3). */
    public function productProfitability(ProductProfitabilityRequest $request, Project $project, ProductProfitability $report): JsonResponse|Response
    {
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;
        $categoryId = $request->filled('category_id') ? $request->integer('category_id') : null;
        $rows = $report->between($from, $to, $categoryId);

        if ($format = $this->format($request)) {
            return $this->exporter->download(ReportTables::productProfitability(
                $rows, $from, $to, $categoryId === null ? null : Category::query()->find($categoryId)?->name,
            ), $format);
        }

        return response()->json(['data' => $rows]);
    }

    /** Sales, cost and profit by day, week, month or year, with the period before it (ATB-12.5). */
    public function salesByPeriod(Request $request, Project $project, SalesByPeriod $report, PeriodResolver $periods): JsonResponse|Response
    {
        $data = $request->validate([
            'granularity' => ['sometimes', Rule::in(SalesByPeriod::GRANULARITIES)],
            'preset' => ['nullable', 'string'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'format' => ['nullable', Rule::in(TableExporter::FORMATS)],
        ]);

        $result = $report->for(
            $periods->resolve($data['preset'] ?? 'this_month', $data['from'] ?? null, $data['to'] ?? null),
            $data['granularity'] ?? 'day',
        );

        if ($format = $this->format($request)) {
            return $this->exporter->download(ReportTables::salesByPeriod($result), $format);
        }

        return response()->json($result);
    }

    /** The file format asked for, or null when the screen asks for the data. */
    private function format(Request $request): ?string
    {
        $format = $request->query('format');

        return is_string($format) && in_array($format, TableExporter::FORMATS, true) ? $format : null;
    }
}
