<?php

namespace App\Http\Controllers;

use App\Accounting\StockPoster;
use App\Http\Requests\Stock\StockCountRequest;
use App\Models\Batch;
use App\Models\Location;
use App\Models\Project;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\Warehouse;
use App\Stock\MovementType;
use App\Stock\StockBalance;
use App\Stock\StockLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Physical counts (ATB-7.6). The sheet lists what the system holds in a warehouse; applying a count
 * records what was found and adjusts the differences through the ledger, in one transaction.
 */
class StockCountController extends Controller
{
    public function __construct(private readonly StockLedger $ledger, private readonly StockPoster $books) {}

    /** What the system holds in a warehouse, by batch and location: the sheet to count against. */
    public function sheet(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate(['warehouse_id' => ['required', 'integer']]);
        $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);

        $rows = StockBalance::query()
            ->with(['batch.product.unit', 'location'])
            ->where('quantity', '>', 0)
            ->whereIn('location_id', Location::query()->where('warehouse_id', $warehouse->id)->select('id'))
            ->get()
            ->sortBy(fn (StockBalance $b): string => $b->batch->product->name.'|'.$b->location->name.'|'.$b->batch_id)
            ->values();

        return response()->json([
            'warehouse' => ['id' => $warehouse->id, 'name' => $warehouse->name],
            'data' => $rows->map(fn (StockBalance $b): array => [
                'batch' => ['id' => $b->batch->id, 'batch_number' => $b->batch->batch_number, 'expiry_date' => $b->batch->expiry_date?->toDateString()],
                'product' => ['id' => $b->batch->product->id, 'code' => $b->batch->product->code, 'name' => $b->batch->product->name, 'unit' => $b->batch->product->unit->name],
                'location' => ['id' => $b->location->id, 'name' => $b->location->name],
                'system' => $this->quantity($b->quantity),
            ])->all(),
        ]);
    }

    /** The counts made, newest first. */
    public function index(Request $request, Project $project): JsonResponse
    {
        /** @var LengthAwarePaginator<int, StockCount> $page */
        $page = StockCount::query()
            ->with(['warehouse', 'creator', 'lines.batch.product', 'lines.location'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (StockCount $c): array => $this->present($c))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function store(StockCountRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();
        $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);
        $userId = $request->user()?->id;

        $keys = [];
        foreach ($data['lines'] as $i => $line) {
            $key = $line['batch_id'].':'.$line['location_id'];
            if (isset($keys[$key])) {
                throw ValidationException::withMessages(["lines.{$i}.batch_id" => __('stock.count_duplicate_line')]);
            }
            $keys[$key] = true;
            if (Location::query()->findOrFail($line['location_id'])->warehouse_id !== $warehouse->id) {
                throw ValidationException::withMessages(["lines.{$i}.location_id" => __('stock.location_of_other_warehouse')]);
            }
        }

        $count = DB::transaction(function () use ($data, $warehouse, $userId): StockCount {
            $count = new StockCount(['warehouse_id' => $warehouse->id, 'reason' => $data['reason']]);
            $count->created_by = $userId;
            $count->save();

            foreach ($data['lines'] as $line) {
                $batch = Batch::query()->findOrFail($line['batch_id']);
                $location = Location::query()->findOrFail($line['location_id']);
                $counted = BigDecimal::of((string) $line['counted']);
                $system = BigDecimal::of($this->ledger->balance($batch, $location));
                $difference = $counted->minus($system);

                if (! $difference->isZero()) {
                    $this->ledger->move($batch, $location, MovementType::Adjustment, (string) $difference, $count, $userId, $data['reason']);
                }

                $count->lines()->create([
                    'batch_id' => $batch->id, 'location_id' => $location->id,
                    'system_quantity' => (string) $system, 'counted_quantity' => (string) $counted,
                    'unit_cost' => (string) $batch->unit_cost,
                    'difference_cost' => (string) $difference->multipliedBy((string) $batch->unit_cost)->toScale(2, RoundingMode::HalfUp),
                ]);
            }

            $this->books->postCount($count, $userId);

            return $count;
        });

        $count->load(['warehouse', 'creator', 'lines.batch.product', 'lines.location']);

        return response()->json($this->present($count), 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(StockCount $count): array
    {
        return [
            'id' => $count->id,
            'created_at' => $count->created_at?->toIso8601String(),
            'warehouse' => ['id' => $count->warehouse->id, 'name' => $count->warehouse->name],
            'reason' => $count->reason,
            'created_by' => $count->creator?->name,
            'lines' => $count->lines->map(fn (StockCountLine $l): array => [
                'batch' => ['id' => $l->batch->id, 'batch_number' => $l->batch->batch_number],
                'product' => ['id' => $l->batch->product->id, 'code' => $l->batch->product->code, 'name' => $l->batch->product->name],
                'location' => ['id' => $l->location->id, 'name' => $l->location->name],
                'system' => $this->quantity($l->system_quantity),
                'counted' => $this->quantity($l->counted_quantity),
                'difference' => $this->quantity((string) BigDecimal::of($l->counted_quantity)->minus($l->system_quantity)),
                'difference_cost' => $l->difference_cost,
            ])->all(),
        ];
    }

    private function quantity(string $value): string
    {
        return (string) BigDecimal::of($value)->toScale(3, RoundingMode::HalfUp);
    }
}
