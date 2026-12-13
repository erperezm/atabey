<?php

namespace App\Sales;

use App\Accounting\SalePoster;
use App\Models\CustomerReturn;
use App\Models\Sale;
use App\Stock\MovementType;
use App\Stock\StockLedger;
use Illuminate\Support\Facades\DB;

/**
 * Voids a sale (ATB-9.1): it is kept, with who voided it and why, and every batch it took goes
 * back to the location it came from. The invoice number is not used again. Voiding twice, or two
 * people voiding at the same moment, puts the goods back only once.
 */
final class SaleVoider
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly SalePayments $payments,
        private readonly SalePoster $books,
    ) {}

    public function void(Sale $sale, ?int $userId, string $reason): void
    {
        DB::transaction(function () use ($sale, $userId, $reason): void {
            $locked = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->isVoided(), 409, __('sales.already_voided'));
            // The goods that came back were already put into stock: voiding would put them in twice.
            abort_if(CustomerReturn::query()->where('sale_id', $locked->id)->exists(), 409, __('sales.has_returns'));

            $locked->load('lines.batches.batch', 'lines.batches.location');
            foreach ($locked->lines as $line) {
                foreach ($line->batches as $taken) {
                    $this->ledger->move($taken->batch, $taken->location, MovementType::Reversal, $taken->quantity, $locked, $userId, $reason);
                }
            }

            // What was taken at the till is voided with it; collected credit blocks the void.
            $this->payments->void($locked, $userId, $reason);
            $this->books->void($locked, $userId);
            $locked->markVoided($userId, $reason);
        });
    }
}
