<?php

namespace App\Http\Controllers;

use App\Http\Requests\Stock\StockTransferRequest;
use App\Models\Batch;
use App\Models\Location;
use App\Models\Project;
use App\Models\StockTransfer;
use App\Stock\InsufficientStockException;
use App\Stock\MovementType;
use App\Stock\StockLedger;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Moves a batch between locations of one warehouse (ATB-7.3). Both movements go through the
 * ledger in one transaction, so the total never changes and a failed move leaves nothing behind.
 * Between warehouses it is a two-step transfer with stock in transit (ATB-7.8).
 */
class StockTransferController extends Controller
{
    public function __construct(private readonly StockLedger $ledger) {}

    /** The moves made, newest first. */
    public function index(Request $request, Project $project): JsonResponse
    {
        /** @var LengthAwarePaginator<int, StockTransfer> $page */
        $page = StockTransfer::query()
            ->with(['batch.product', 'from.warehouse', 'to.warehouse', 'creator'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (StockTransfer $t): array => $this->present($t))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function store(StockTransferRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();
        $batch = Batch::query()->findOrFail($data['batch_id']);
        $from = Location::query()->findOrFail($data['from_location_id']);
        $to = Location::query()->findOrFail($data['to_location_id']);
        $quantity = (string) $data['quantity'];
        $userId = $request->user()?->id;

        try {
            $transfer = DB::transaction(function () use ($batch, $from, $to, $quantity, $data, $userId): StockTransfer {
                $transfer = new StockTransfer([
                    'batch_id' => $batch->id, 'from_location_id' => $from->id, 'to_location_id' => $to->id,
                    'quantity' => $quantity, 'note' => $data['note'] ?? null,
                ]);
                $transfer->created_by = $userId;
                $transfer->save();

                // Out first: it fails when the origin does not hold that much.
                $this->ledger->move($batch, $from, MovementType::TransferOut, (string) BigDecimal::of($quantity)->negated(), $transfer, $userId, $data['note'] ?? null);
                $this->ledger->move($batch, $to, MovementType::TransferIn, $quantity, $transfer, $userId, $data['note'] ?? null);

                return $transfer;
            });
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['to_location_id' => $e->getMessage()]);
        }

        return response()->json($this->present($transfer->refresh()->load(['batch.product', 'from.warehouse', 'to.warehouse', 'creator'])), 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(StockTransfer $transfer): array
    {
        return [
            'id' => $transfer->id,
            'created_at' => $transfer->created_at?->toIso8601String(),
            'product' => ['id' => $transfer->batch->product->id, 'code' => $transfer->batch->product->code, 'name' => $transfer->batch->product->name],
            'batch' => ['id' => $transfer->batch->id, 'batch_number' => $transfer->batch->batch_number, 'expiry_date' => $transfer->batch->expiry_date?->toDateString()],
            'from' => ['id' => $transfer->from->id, 'name' => $transfer->from->name, 'warehouse' => $transfer->from->warehouse->name],
            'to' => ['id' => $transfer->to->id, 'name' => $transfer->to->name, 'warehouse' => $transfer->to->warehouse->name],
            'quantity' => $transfer->quantity,
            'note' => $transfer->note,
            'created_by' => $transfer->creator === null ? null : ['id' => $transfer->creator->id, 'name' => $transfer->creator->name],
        ];
    }
}
