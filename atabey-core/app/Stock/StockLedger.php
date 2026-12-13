<?php

namespace App\Stock;

use App\Models\Batch;
use App\Models\Location;
use App\Models\StockTransfer;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only way stock changes (ATB-7.2, ADR 0008). Every call writes a movement and updates the
 * balance of the batch in that location inside one transaction, holding a lock on the balance
 * row, so two simultaneous sales cannot take the same last unit. A balance never goes below zero.
 *
 * Quantities are text such as `'12.500'`, in the base unit of the product.
 */
final class StockLedger
{
    /** Goods come in: adds to the location. */
    public function receive(Batch $batch, Location $location, string $quantity, ?Model $source = null, ?int $userId = null, ?string $note = null): StockMovement
    {
        $this->assertCanReceive($location);

        return $this->record($batch, $location, MovementType::Receipt, $this->positive($quantity), $source, $userId, $note);
    }

    /**
     * Goods go out (a sale, internal use…): takes away from the location, or fails. A batch past
     * its expiry date cannot be sold; it leaves as shrinkage or a transfer instead (ATB-7.5).
     */
    public function issue(Batch $batch, Location $location, string $quantity, ?Model $source = null, ?int $userId = null, ?string $note = null): StockMovement
    {
        if ($batch->isExpired()) {
            throw new ExpiredBatchException((string) $batch->expiry_date?->toDateString());
        }

        return $this->record($batch, $location, MovementType::Issue, $this->positive($quantity)->negated(), $source, $userId, $note);
    }

    /**
     * Any other movement, with the sign it already has: shrinkage and transfer-out are negative,
     * transfer-in and a reversal are positive, an adjustment can be either.
     */
    public function move(Batch $batch, Location $location, MovementType $type, string $signedQuantity, ?Model $source = null, ?int $userId = null, ?string $note = null): StockMovement
    {
        $quantity = BigDecimal::of($signedQuantity);
        if ($quantity->isZero()) {
            throw new InvalidArgumentException('A movement needs a quantity.');
        }
        if ($quantity->isPositive() && ! in_array($type, [MovementType::Adjustment, MovementType::Reversal, MovementType::CustomerReturn], true)) {
            // Adding stock to a location is only allowed where stock may be received; putting back
            // what a voided document took, or a customer brought back, is always allowed.
            $this->assertCanReceive($location);
        }

        return $this->record($batch, $location, $type, $quantity, $source, $userId, $note);
    }

    /** What a location holds of a batch (zero when it never had any). */
    public function balance(Batch $batch, Location $location): string
    {
        $value = StockBalance::query()->where('batch_id', $batch->id)->where('location_id', $location->id)->value('quantity');

        return $this->text(BigDecimal::of($value ?? '0'));
    }

    /**
     * Whether any batch still has stock in the location (or in any location of the warehouse), or,
     * for a warehouse, goods in transit are on their way to it (ATB-7.8).
     */
    public function holdsStock(?int $locationId = null, ?int $warehouseId = null): bool
    {
        $inStock = StockBalance::query()
            ->where('quantity', '>', 0)
            ->when($locationId !== null, fn ($q) => $q->where('location_id', $locationId))
            ->when($warehouseId !== null, fn ($q) => $q->whereIn('location_id', Location::query()->where('warehouse_id', $warehouseId)->select('id')))
            ->exists();

        return $inStock || ($warehouseId !== null && StockTransfer::query()
            ->where('status', TransferStatus::InTransit->value)->where('to_warehouse_id', $warehouseId)->exists());
    }

    private function record(Batch $batch, Location $location, MovementType $type, BigDecimal $quantity, ?Model $source, ?int $userId, ?string $note): StockMovement
    {
        return DB::transaction(function () use ($batch, $location, $type, $quantity, $source, $userId, $note): StockMovement {
            // Make sure the row exists, then lock it: the next writer waits here until we commit.
            StockBalance::query()->insertOrIgnore([
                'project_id' => $batch->project_id, 'batch_id' => $batch->id, 'location_id' => $location->id,
                'quantity' => '0.000', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $balance = StockBalance::query()->where('batch_id', $batch->id)->where('location_id', $location->id)
                ->lockForUpdate()->firstOrFail();

            $current = BigDecimal::of($balance->quantity);
            $after = $current->plus($quantity);
            if ($after->isNegative()) {
                throw new InsufficientStockException($this->text($current), $this->text($quantity->abs()));
            }

            $balance->forceFill(['quantity' => $this->text($after)])->save();

            $movement = new StockMovement([
                'batch_id' => $batch->id, 'location_id' => $location->id, 'type' => $type,
                'quantity' => $this->text($quantity), 'balance_after' => $this->text($after),
                'source_type' => $source?->getMorphClass(), 'source_id' => $source?->getKey(),
                'note' => $note, 'created_by' => $userId,
            ]);
            $movement->save();

            return $movement;
        });
    }

    /** New stock only goes to an active location of an active warehouse. */
    private function assertCanReceive(Location $location): void
    {
        if (! $location->active || ! $location->warehouse->active) {
            throw new InvalidArgumentException(__('stock.location_inactive'));
        }
    }

    private function positive(string $quantity): BigDecimal
    {
        $value = BigDecimal::of($quantity);
        if (! $value->isPositive()) {
            throw new InvalidArgumentException('The quantity must be more than zero.');
        }

        return $value;
    }

    private function text(BigDecimal $value): string
    {
        return (string) $value->toScale(3, RoundingMode::HalfUp);
    }
}
