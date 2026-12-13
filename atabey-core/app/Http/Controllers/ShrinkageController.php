<?php

namespace App\Http\Controllers;

use App\Accounting\StockPoster;
use App\Http\Requests\Shrinkage\ShrinkageRequest;
use App\Http\Requests\VoidRequest;
use App\Models\Batch;
use App\Models\Location;
use App\Models\Project;
use App\Models\Shrinkage;
use App\Stock\InsufficientStockException;
use App\Stock\MovementType;
use App\Stock\StockLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writing off goods as shrinkage (ATB-7.4). The stock leaves through the ledger and the cost of
 * what was lost is fixed at that moment, in the same transaction.
 */
class ShrinkageController extends Controller
{
    public function __construct(private readonly StockLedger $ledger, private readonly StockPoster $books) {}

    /** The write-offs made, newest first; filter by `reason_id` or `batch_id`. */
    public function index(Request $request, Project $project): JsonResponse
    {
        /** @var LengthAwarePaginator<int, Shrinkage> $page */
        $page = Shrinkage::query()
            ->with(['batch.product', 'location.warehouse', 'reason', 'creator', 'voider'])
            ->when($request->filled('reason_id'), fn ($q) => $q->where('shrinkage_reason_id', $request->integer('reason_id')))
            ->when($request->filled('batch_id'), fn ($q) => $q->where('batch_id', $request->integer('batch_id')))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 25));

        $showCost = $request->user()?->can('cost.view') === true;

        return response()->json([
            'data' => $page->getCollection()->map(fn (Shrinkage $s): array => $this->present($s, $showCost))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function store(ShrinkageRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();
        $batch = Batch::query()->findOrFail($data['batch_id']);
        $location = Location::query()->findOrFail($data['location_id']);
        $quantity = (string) $data['quantity'];
        $userId = $request->user()?->id;
        $unitCost = (string) $batch->unit_cost;
        $total = (string) BigDecimal::of($quantity)->multipliedBy($unitCost)->toScale(2, RoundingMode::HalfUp);

        try {
            $shrinkage = DB::transaction(function () use ($batch, $location, $quantity, $unitCost, $total, $data, $userId): Shrinkage {
                $shrinkage = new Shrinkage([
                    'batch_id' => $batch->id, 'location_id' => $location->id,
                    'shrinkage_reason_id' => $data['shrinkage_reason_id'], 'quantity' => $quantity,
                    'unit_cost' => $unitCost, 'total_cost' => $total, 'note' => $data['note'] ?? null,
                ]);
                $shrinkage->created_by = $userId;
                $shrinkage->save();

                $this->ledger->move($batch, $location, MovementType::Shrinkage, (string) BigDecimal::of($quantity)->negated(), $shrinkage, $userId, $data['note'] ?? null);
                $this->books->postShrinkage($shrinkage, $userId);

                return $shrinkage;
            });
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }

        $shrinkage = Shrinkage::query()->with(['batch.product', 'location.warehouse', 'reason', 'creator', 'voider'])->findOrFail($shrinkage->id);

        return response()->json($this->present($shrinkage, $request->user()?->can('cost.view') === true), 201);
    }

    /** Voids a write-off with a reason (ATB-9.1): the goods come back to where they were taken from. */
    public function void(VoidRequest $request, Project $project, Shrinkage $shrinkage): JsonResponse
    {
        $userId = $request->user()?->id;
        $reason = $request->string('reason')->toString();

        DB::transaction(function () use ($shrinkage, $userId, $reason): void {
            $locked = Shrinkage::query()->whereKey($shrinkage->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->isVoided(), 409, __('shrinkage.already_voided'));

            $this->ledger->move($locked->batch, $locked->location, MovementType::Reversal, $locked->quantity, $locked, $userId, $reason);
            $this->books->voidShrinkage($locked, $userId);
            $locked->markVoided($userId, $reason);
        });

        $fresh = Shrinkage::query()->with(['batch.product', 'location.warehouse', 'reason', 'creator', 'voider'])->findOrFail($shrinkage->id);

        return response()->json($this->present($fresh, $request->user()?->can('cost.view') === true));
    }

    /** Deletes a voided write-off after review (ATB-9.2). The stock movements stay as history. */
    public function destroy(Project $project, Shrinkage $shrinkage): Response
    {
        abort_unless($shrinkage->isVoided(), 409, __('shrinkage.delete_only_voided'));
        $shrinkage->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Shrinkage $s, bool $showCost): array
    {
        $row = [
            'id' => $s->id,
            'batch' => [
                'id' => $s->batch->id, 'batch_number' => $s->batch->batch_number,
                'expiry_date' => $s->batch->expiry_date?->toDateString(),
                'product' => ['id' => $s->batch->product->id, 'code' => $s->batch->product->code, 'name' => $s->batch->product->name],
            ],
            'location' => ['id' => $s->location->id, 'name' => $s->location->name, 'warehouse' => ['id' => $s->location->warehouse->id, 'name' => $s->location->warehouse->name]],
            'reason' => ['id' => $s->reason->id, 'name' => $s->reason->name],
            'quantity' => $s->quantity,
            'note' => $s->note,
            'voided' => $s->voidSummary(),
            'created_by' => $s->creator?->name,
            'created_at' => $s->created_at?->toIso8601String(),
        ];

        // What it cost is shown only to those who may see costs.
        if ($showCost) {
            $row['unit_cost'] = $s->unit_cost;
            $row['total_cost'] = $s->total_cost;
        }

        return $row;
    }
}
