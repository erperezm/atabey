<?php

namespace App\Purchasing;

use App\Models\Purchase;
use App\Stock\InsufficientStockException;
use App\Stock\MovementType;
use App\Stock\StockLedger;
use App\Stock\StockMovement;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Voids a confirmed purchase (ATB-9.1): the goods it received leave the stock again, and the
 * purchase stays with who voided it and why. It is only possible while the goods are untouched:
 * once any batch of the purchase was sold, moved, written off or counted, voiding would erase
 * stock that is no longer there, so the sale or movement has to be voided first.
 */
final class PurchaseVoider
{
    public function __construct(private readonly StockLedger $ledger) {}

    public function void(Purchase $purchase, ?int $userId, string $reason): void
    {
        DB::transaction(function () use ($purchase, $userId, $reason): void {
            $locked = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === PurchaseStatus::Confirmed, 409, __('purchases.void_only_confirmed'));

            $receipts = StockMovement::query()
                ->where('source_type', $locked->getMorphClass())->where('source_id', $locked->id)
                ->where('type', MovementType::Receipt->value)->with(['batch', 'location'])->orderBy('id')->get();

            // Anything else that happened to these batches means the goods are not all there.
            $touched = StockMovement::query()->whereIn('batch_id', $receipts->pluck('batch_id'))
                ->whereNotIn('id', $receipts->pluck('id'))->exists();
            abort_if($touched, 409, __('purchases.void_goods_moved'));

            try {
                foreach ($receipts as $receipt) {
                    $this->ledger->move($receipt->batch, $receipt->location, MovementType::Reversal, (string) BigDecimal::of($receipt->quantity)->negated(), $locked, $userId, $reason);
                }
            } catch (InsufficientStockException) {
                abort(409, __('purchases.void_goods_moved'));
            }

            $locked->forceFill(['status' => PurchaseStatus::Voided])->save();
            $locked->markVoided($userId, $reason);
        });
    }
}
