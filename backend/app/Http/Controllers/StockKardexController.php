<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Models\Project;
use App\Stock\StockMovement;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The kardex of a product (ATB-7.7): every movement of the ledger, newest first, with the balance
 * the product had after it. The balance counts the whole project or one warehouse, and is worked
 * out by the database over all earlier movements, so a later page still shows the right number.
 */
class StockKardexController extends Controller
{
    public function show(Request $request, Project $project, Product $product): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['sometimes', 'nullable', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $warehouseId = $data['warehouse_id'] ?? null;

        /** @var LengthAwarePaginator<int, StockMovement> $page */
        $page = StockMovement::query()
            ->join('batches', 'batches.id', '=', 'stock_movements.batch_id')
            ->where('batches.product_id', $product->id)
            ->when($warehouseId !== null, fn ($q) => $q->whereIn(
                'stock_movements.location_id',
                Location::query()->where('warehouse_id', $warehouseId)->select('id'),
            ))
            ->with(['batch', 'location.warehouse', 'user'])
            ->select('stock_movements.*')
            ->selectRaw('SUM(stock_movements.quantity) OVER (ORDER BY stock_movements.id) as running_balance')
            ->orderByDesc('stock_movements.id')
            ->paginate($request->integer('per_page', 25));

        return response()->json([
            'product' => ['id' => $product->id, 'code' => $product->code, 'name' => $product->name],
            'data' => $page->getCollection()->map(fn (StockMovement $m): array => [
                'id' => $m->id,
                'created_at' => $m->created_at->toIso8601String(),
                'type' => $m->type->value,
                'quantity' => $m->quantity,
                'balance' => (string) BigDecimal::of((string) $m->getAttribute('running_balance'))->toScale(3, RoundingMode::HalfUp),
                'batch' => ['id' => $m->batch->id, 'batch_number' => $m->batch->batch_number],
                'location' => ['id' => $m->location->id, 'name' => $m->location->name, 'warehouse' => $m->location->warehouse->name],
                'note' => $m->note,
                'created_by' => $m->user?->name,
            ])->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }
}
