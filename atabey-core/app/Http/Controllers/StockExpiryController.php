<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Project;
use App\Stock\StockBalance;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Batches with stock that are past their expiry date or will be within the project's warning
 * period (ATB-7.5), soonest first. Read-only; the same counts feed the indicator on the home page.
 */
class StockExpiryController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate(['warehouse_id' => ['sometimes', 'nullable', 'integer']]);
        $warehouseId = $data['warehouse_id'] ?? null;
        $today = Carbon::today();
        $limit = $today->copy()->addDays($project->expiry_warning_days);

        $balances = StockBalance::query()
            ->with('location.warehouse')
            ->where('quantity', '>', 0)
            ->whereIn('batch_id', Batch::query()->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', $limit)->select('id'))
            ->when($warehouseId !== null, fn ($q) => $q->whereHas('location', fn ($l) => $l->where('warehouse_id', $warehouseId)))
            ->get()
            ->groupBy('batch_id');

        $rows = Batch::query()->with('product.unit')->whereIn('id', $balances->keys())
            ->orderBy('expiry_date')->orderBy('id')->get()
            ->map(function (Batch $batch) use ($balances, $today): array {
                $held = $balances[$batch->id];
                $expiry = $batch->expiry_date ?? $today;
                // Whole days from today: negative once expired.
                $days = (int) $today->diffInDays($expiry->copy()->startOfDay(), false);

                return [
                    'batch' => ['id' => $batch->id, 'batch_number' => $batch->batch_number, 'expiry_date' => $expiry->toDateString()],
                    'product' => ['id' => $batch->product->id, 'code' => $batch->product->code, 'name' => $batch->product->name, 'unit' => $batch->product->unit->name],
                    'status' => $days < 0 ? 'expired' : 'expiring',
                    'days_left' => $days,
                    'quantity' => (string) BigDecimal::sum(...$held->pluck('quantity')->map(fn ($q) => BigDecimal::of($q))->all())->toScale(3, RoundingMode::HalfUp),
                    'locations' => $held->map(fn (StockBalance $b): array => [
                        'location_id' => $b->location_id, 'location' => $b->location->name,
                        'warehouse_id' => $b->location->warehouse_id, 'warehouse' => $b->location->warehouse->name,
                        'quantity' => (string) BigDecimal::of($b->quantity)->toScale(3, RoundingMode::HalfUp),
                    ])->values()->all(),
                ];
            })->values();

        return response()->json([
            'warning_days' => $project->expiry_warning_days,
            'expired_count' => $rows->where('status', 'expired')->count(),
            'expiring_count' => $rows->where('status', 'expiring')->count(),
            'data' => $rows,
        ]);
    }
}
