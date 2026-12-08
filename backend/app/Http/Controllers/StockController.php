<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Product;
use App\Models\Project;
use App\Models\StockTransfer;
use App\Projects\CurrentProject;
use App\Stock\StockBalance;
use App\Stock\TransferStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * What the project has and where (ATB-7.2): a summary per product and, for one product, its
 * batches with expiry and the locations that hold them. Read-only: stock changes through
 * documents (purchases, sales, transfers…) that go through the ledger.
 */
class StockController extends Controller
{
    /**
     * One page of products that have stock, with their total and the total per warehouse.
     * `warehouse_id` narrows it to one warehouse; `q` looks in the code and name.
     */
    public function index(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'warehouse_id' => ['sometimes', 'nullable', 'integer', Rule::exists('warehouses', 'id')->where('project_id', $project->id)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $search = trim((string) ($data['q'] ?? ''));
        $warehouseId = $data['warehouse_id'] ?? null;

        // Quantity per product, optionally of one warehouse only.
        $totals = StockBalance::query()
            ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
            ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
            ->where('stock_balances.quantity', '>', 0)
            ->when($warehouseId !== null, fn ($q) => $q->where('locations.warehouse_id', $warehouseId))
            ->groupBy('batches.product_id')
            ->selectRaw('batches.product_id, SUM(stock_balances.quantity) as quantity, MIN(batches.expiry_date) as next_expiry');

        $page = Product::query()
            ->joinSub($totals, 'totals', 'totals.product_id', '=', 'products.id')
            ->with('unit')
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->where(fn ($inner) => $inner->where('products.name', 'like', $like)->orWhere('products.code', 'like', $like));
            })
            ->orderBy('products.name')
            ->select('products.*', 'totals.quantity as stock_quantity', 'totals.next_expiry')
            ->paginate($request->integer('per_page', 25));

        $ids = $page->getCollection()->pluck('id')->all();
        $perWarehouse = $this->perWarehouse($ids);
        $inTransit = $this->inTransit($ids);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Product $product): array => [
                'product' => ['id' => $product->id, 'code' => $product->code, 'name' => $product->name, 'unit' => $product->unit->name],
                'quantity' => $this->quantity((string) $product->getAttribute('stock_quantity')),
                'min_stock' => $this->quantity($product->min_stock),
                // Below the minimum counts the whole project, whatever warehouse is being looked at.
                'low' => BigDecimal::of($this->totalOf($perWarehouse[$product->id] ?? []))->isLessThan(BigDecimal::of($product->min_stock)),
                // On its way between warehouses: not in any location, but still the project's.
                'in_transit' => $inTransit[$product->id] ?? '0.000',
                'next_expiry' => $product->getAttribute('next_expiry') === null ? null : Carbon::parse($product->getAttribute('next_expiry'))->toDateString(),
                'warehouses' => $perWarehouse[$product->id] ?? [],
            ])->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /** The batches of one product that still have stock, soonest expiry first, with where each is. */
    public function show(Request $request, Project $project, Product $product): JsonResponse
    {
        $balances = StockBalance::query()
            ->with(['location.warehouse'])
            ->whereIn('batch_id', Batch::query()->where('product_id', $product->id)->select('id'))
            ->where('quantity', '>', 0)
            ->get()
            ->groupBy('batch_id');

        $batches = Batch::query()->whereIn('id', $balances->keys())
            // Batches with an expiry first (soonest first), the rest after, oldest first.
            ->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderBy('id')
            ->get();

        return response()->json([
            'product' => ['id' => $product->id, 'code' => $product->code, 'name' => $product->name, 'unit' => $product->unit->name],
            'batches' => $batches->map(function (Batch $batch) use ($balances): array {
                $rows = $balances[$batch->id];

                return [
                    'id' => $batch->id,
                    'batch_number' => $batch->batch_number,
                    'expiry_date' => $batch->expiry_date?->toDateString(),
                    'expired' => $batch->isExpired(),
                    'quantity' => $this->quantity($this->sum($rows->pluck('quantity')->all())),
                    'locations' => $rows->map(fn (StockBalance $b): array => [
                        'location_id' => $b->location_id,
                        'location' => $b->location->name,
                        'warehouse_id' => $b->location->warehouse_id,
                        'warehouse' => $b->location->warehouse->name,
                        'quantity' => $this->quantity($b->quantity),
                    ])->values(),
                ];
            })->values(),
        ]);
    }

    /**
     * What is on its way between warehouses, by product (ATB-7.8).
     *
     * @param  list<int>  $productIds
     * @return array<int, string>
     */
    private function inTransit(array $productIds): array
    {
        $rows = StockTransfer::query()
            ->join('batches', 'batches.id', '=', 'stock_transfers.batch_id')
            ->where('stock_transfers.status', TransferStatus::InTransit->value)
            ->whereIn('batches.product_id', $productIds)
            ->groupBy('batches.product_id')
            ->selectRaw('batches.product_id, SUM(stock_transfers.quantity) as quantity')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->getAttribute('product_id')] = $this->quantity((string) $row->getAttribute('quantity'));
        }

        return $result;
    }

    /**
     * Quantity per warehouse for these products, with the whole project's quantity in each.
     *
     * @param  list<int>  $productIds
     * @return array<int, list<array{warehouse_id: int, warehouse: string, quantity: string}>>
     */
    private function perWarehouse(array $productIds): array
    {
        $rows = DB::table('stock_balances')
            ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
            ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
            ->join('warehouses', 'warehouses.id', '=', 'locations.warehouse_id')
            ->whereIn('batches.product_id', $productIds)
            ->where('stock_balances.quantity', '>', 0)
            ->where('stock_balances.project_id', app(CurrentProject::class)->id())
            ->groupBy('batches.product_id', 'warehouses.id', 'warehouses.name')
            ->orderBy('warehouses.name')
            ->selectRaw('batches.product_id, warehouses.id as warehouse_id, warehouses.name as warehouse, SUM(stock_balances.quantity) as quantity')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->product_id][] = [
                'warehouse_id' => (int) $row->warehouse_id,
                'warehouse' => (string) $row->warehouse,
                'quantity' => $this->quantity((string) $row->quantity),
            ];
        }

        return $result;
    }

    /**
     * @param  list<array{quantity: string}>  $rows
     */
    private function totalOf(array $rows): string
    {
        return $this->sum(array_column($rows, 'quantity'));
    }

    /**
     * @param  list<string>  $values
     */
    private function sum(array $values): string
    {
        return (string) array_reduce($values, fn (BigDecimal $carry, string $v): BigDecimal => $carry->plus($v), BigDecimal::zero());
    }

    private function quantity(string $value): string
    {
        return (string) BigDecimal::of($value)->toScale(3, RoundingMode::HalfUp);
    }
}
