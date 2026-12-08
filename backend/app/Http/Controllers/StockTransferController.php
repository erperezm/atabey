<?php

namespace App\Http\Controllers;

use App\Http\Requests\Stock\StockShipmentRequest;
use App\Http\Requests\Stock\StockTransferRequest;
use App\Http\Requests\Stock\StockTransitRequest;
use App\Http\Requests\VoidRequest;
use App\Models\Batch;
use App\Models\Location;
use App\Models\Project;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Stock\InsufficientStockException;
use App\Stock\MovementType;
use App\Stock\StockLedger;
use App\Stock\TransferStatus;
use App\Warehouse\DefaultLocation;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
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
    public function __construct(private readonly StockLedger $ledger, private readonly DefaultLocation $defaults) {}

    /** The moves made, newest first; `status=in_transit` lists only what is on its way. */
    public function index(Request $request, Project $project): JsonResponse
    {
        /** @var LengthAwarePaginator<int, StockTransfer> $page */
        $page = StockTransfer::query()
            ->with(['batch.product', 'from.warehouse', 'to.warehouse', 'toWarehouse', 'creator', 'receiver', 'voider'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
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
                    'status' => TransferStatus::Completed, 'to_warehouse_id' => $to->warehouse_id,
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

        return response()->json($this->present($this->fresh($transfer)), 201);
    }

    /**
     * Sends a batch to another warehouse (ATB-7.8, step one): it leaves its location now and waits
     * on the transfer, in transit, until the destination receives it.
     */
    public function ship(StockShipmentRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();
        $batch = Batch::query()->findOrFail($data['batch_id']);
        $from = Location::query()->findOrFail($data['from_location_id']);
        $quantity = (string) $data['quantity'];
        $userId = $request->user()?->id;

        try {
            $transfer = DB::transaction(function () use ($batch, $from, $quantity, $data, $userId): StockTransfer {
                $transfer = new StockTransfer([
                    'batch_id' => $batch->id, 'from_location_id' => $from->id, 'to_warehouse_id' => $data['to_warehouse_id'],
                    'quantity' => $quantity, 'note' => $data['note'] ?? null, 'status' => TransferStatus::InTransit,
                ]);
                $transfer->created_by = $userId;
                $transfer->save();
                $this->ledger->move($batch, $from, MovementType::TransferOut, (string) BigDecimal::of($quantity)->negated(), $transfer, $userId, $data['note'] ?? null);

                return $transfer;
            });
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }

        return response()->json($this->present($this->fresh($transfer)), 201);
    }

    /** Receives goods in transit (ATB-7.8, step two) into a place of the destination warehouse. */
    public function receive(StockTransitRequest $request, Project $project, StockTransfer $transfer): JsonResponse
    {
        return $this->land($request, $transfer, TransferStatus::Received, (int) $transfer->to_warehouse_id);
    }

    /** Calls goods in transit back: they return to a place of the origin warehouse. */
    public function cancel(StockTransitRequest $request, Project $project, StockTransfer $transfer): JsonResponse
    {
        return $this->land($request, $transfer, TransferStatus::Cancelled, $transfer->from->warehouse_id);
    }

    /** Puts goods that are in transit into a place of a warehouse and closes the transfer. */
    private function land(StockTransitRequest $request, StockTransfer $transfer, TransferStatus $final, int $warehouseId): JsonResponse
    {
        $userId = $request->user()?->id;

        try {
            DB::transaction(function () use ($request, $transfer, $final, $warehouseId, $userId): void {
                // Lock the row so two people cannot receive the same goods.
                $locked = StockTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
                abort_unless($locked->status === TransferStatus::InTransit, 409, __('stock.not_in_transit'));

                $warehouse = Warehouse::query()->findOrFail($warehouseId);
                $location = $request->filled('location_id')
                    ? Location::query()->findOrFail($request->integer('location_id'))
                    : $this->defaults->inWarehouse($warehouse);
                if ($location->warehouse_id !== $warehouse->id) {
                    throw ValidationException::withMessages(['location_id' => __('stock.location_of_other_warehouse')]);
                }

                $batch = Batch::query()->findOrFail($locked->batch_id);
                $this->ledger->move($batch, $location, MovementType::TransferIn, $locked->quantity, $locked, $userId, $locked->note);
                // A cancelled transfer keeps the place it was meant for empty: the goods never got there.
                $locked->forceFill([
                    'status' => $final,
                    'to_location_id' => $final === TransferStatus::Received ? $location->id : null,
                    'received_at' => Carbon::now(),
                    'received_by' => $userId,
                ])->save();
            });
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['location_id' => $e->getMessage()]);
        }

        return response()->json($this->present($this->fresh($transfer)));
    }

    /**
     * Voids a transfer that was made or received (ATB-9.1): the goods go back to the place they
     * left. If they are no longer where they arrived (sold or moved on), it cannot be voided.
     * Goods still in transit are called back with the cancel action instead.
     */
    public function void(VoidRequest $request, Project $project, StockTransfer $transfer): JsonResponse
    {
        $userId = $request->user()?->id;
        $reason = $request->string('reason')->toString();

        DB::transaction(function () use ($transfer, $userId, $reason): void {
            $locked = StockTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, [TransferStatus::Completed, TransferStatus::Received], true), 409, __('stock.void_not_possible'));

            $batch = Batch::query()->findOrFail($locked->batch_id);
            $arrived = Location::query()->findOrFail($locked->to_location_id);
            $origin = Location::query()->findOrFail($locked->from_location_id);

            try {
                $this->ledger->move($batch, $arrived, MovementType::Reversal, (string) BigDecimal::of($locked->quantity)->negated(), $locked, $userId, $reason);
            } catch (InsufficientStockException) {
                abort(409, __('stock.void_goods_moved'));
            }
            $this->ledger->move($batch, $origin, MovementType::Reversal, $locked->quantity, $locked, $userId, $reason);

            $locked->forceFill(['status' => TransferStatus::Voided])->save();
            $locked->markVoided($userId, $reason);
        });

        return response()->json($this->present($this->fresh($transfer)));
    }

    /** Deletes a voided transfer after review (ATB-9.2). The stock movements stay as history. */
    public function destroy(Project $project, StockTransfer $transfer): Response
    {
        abort_unless($transfer->status === TransferStatus::Voided, 409, __('stock.delete_only_voided'));
        $transfer->delete();

        return response()->noContent();
    }

    private function fresh(StockTransfer $transfer): StockTransfer
    {
        return $transfer->refresh()->load(['batch.product', 'from.warehouse', 'to.warehouse', 'toWarehouse', 'creator', 'receiver', 'voider']);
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
            'status' => $transfer->status->value,
            // Null while the goods are in transit: the place is chosen when they are received.
            'to' => $transfer->to === null ? null : ['id' => $transfer->to->id, 'name' => $transfer->to->name, 'warehouse' => $transfer->to->warehouse->name],
            'to_warehouse' => $transfer->toWarehouse === null ? null : ['id' => $transfer->toWarehouse->id, 'name' => $transfer->toWarehouse->name],
            'received_at' => $transfer->received_at?->toIso8601String(),
            'received_by' => $transfer->receiver === null ? null : ['id' => $transfer->receiver->id, 'name' => $transfer->receiver->name],
            'quantity' => $transfer->quantity,
            'note' => $transfer->note,
            'voided' => $transfer->voidSummary(),
            'created_by' => $transfer->creator === null ? null : ['id' => $transfer->creator->id, 'name' => $transfer->creator->name],
        ];
    }
}
