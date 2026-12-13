<?php

namespace App\Stock;

use App\Models\Batch;
use App\Models\Location;
use App\Models\StockTransfer;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;

/**
 * Writes the stock transfers (ATB-7.3, ATB-7.8): a move inside a warehouse, goods sent to another
 * warehouse, and their landing. Shared by the transfers API and the spreadsheet import (ATB-5.10).
 * It validates nothing and opens no transaction: the caller does both, and translates
 * `InsufficientStockException` and `InvalidArgumentException` from the ledger.
 */
class TransferWriter
{
    public function __construct(private readonly StockLedger $ledger) {}

    /** Moves a batch between two locations of one warehouse: out first, since it fails when the origin holds less. */
    public function move(Batch $batch, Location $from, Location $to, string $quantity, ?string $note, ?int $userId): StockTransfer
    {
        $transfer = new StockTransfer([
            'batch_id' => $batch->id, 'from_location_id' => $from->id, 'to_location_id' => $to->id,
            'quantity' => $quantity, 'note' => $note,
            'status' => TransferStatus::Completed, 'to_warehouse_id' => $to->warehouse_id,
        ]);
        $transfer->created_by = $userId;
        $transfer->save();

        $this->ledger->move($batch, $from, MovementType::TransferOut, (string) BigDecimal::of($quantity)->negated(), $transfer, $userId, $note);
        $this->ledger->move($batch, $to, MovementType::TransferIn, $quantity, $transfer, $userId, $note);

        return $transfer;
    }

    /** Sends a batch to another warehouse: it leaves its location and waits in transit. */
    public function ship(Batch $batch, Location $from, int $toWarehouseId, string $quantity, ?string $note, ?int $userId): StockTransfer
    {
        $transfer = new StockTransfer([
            'batch_id' => $batch->id, 'from_location_id' => $from->id, 'to_warehouse_id' => $toWarehouseId,
            'quantity' => $quantity, 'note' => $note, 'status' => TransferStatus::InTransit,
        ]);
        $transfer->created_by = $userId;
        $transfer->save();
        $this->ledger->move($batch, $from, MovementType::TransferOut, (string) BigDecimal::of($quantity)->negated(), $transfer, $userId, $note);

        return $transfer;
    }

    /** Puts the locked in-transit goods into a location and closes the transfer as received or cancelled. */
    public function land(StockTransfer $locked, TransferStatus $final, Location $location, ?int $userId): void
    {
        $batch = Batch::query()->findOrFail($locked->batch_id);
        $this->ledger->move($batch, $location, MovementType::TransferIn, $locked->quantity, $locked, $userId, $locked->note);
        // A cancelled transfer keeps the place it was meant for empty: the goods never got there.
        $locked->forceFill([
            'status' => $final,
            'to_location_id' => $final === TransferStatus::Received ? $location->id : null,
            'received_at' => Carbon::now(),
            'received_by' => $userId,
        ])->save();
    }
}
