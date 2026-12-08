<?php

namespace App\Reports;

use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\SaleLineBatch;
use App\Models\Shrinkage;
use App\Money\Scale;
use App\Purchasing\PurchaseStatus;
use App\Stock\StockBalance;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * For each confirmed purchase (a batch or container): what was invested, what was sold and
 * earned, what is left in stock and what was lost to shrinkage (ATB-12.1). All in pesos.
 *
 * Invested is what the goods cost once the expenses were shared in. Sales count without ITBIS
 * and after discounts; a voided sale or shrinkage counts for nothing. When one invoice line took
 * goods from several batches, its amount is shared by the quantity each batch gave.
 */
final class PurchaseProfitability
{
    /**
     * @return list<array<string, mixed>>
     */
    public function between(?string $from, ?string $to, ?int $purchaseId = null): array
    {
        $purchases = Purchase::query()
            ->where('status', PurchaseStatus::Confirmed->value)->whereNull('voided_at')
            ->when($from !== null, fn ($q) => $q->whereDate('purchase_date', '>=', $from))
            ->when($to !== null, fn ($q) => $q->whereDate('purchase_date', '<=', $to))
            ->when($purchaseId !== null, fn ($q) => $q->whereKey($purchaseId))
            ->with(['supplier', 'lines.packaging', 'lines.product'])
            ->orderByDesc('purchase_date')->orderByDesc('id')
            ->get();

        $rows = [];
        foreach ($purchases as $purchase) {
            $rows[] = $this->row($purchase);
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function row(Purchase $purchase): array
    {
        $totals = ['invested' => BigDecimal::zero(), 'sold_quantity' => BigDecimal::zero(), 'sales' => BigDecimal::zero(),
            'cost_of_sales' => BigDecimal::zero(), 'stock_quantity' => BigDecimal::zero(), 'stock_value' => BigDecimal::zero(),
            'lost_quantity' => BigDecimal::zero(), 'lost_cost' => BigDecimal::zero(), 'received_quantity' => BigDecimal::zero()];

        $batches = [];
        foreach ($purchase->lines as $line) {
            if ($line->batch_id === null) {
                continue;
            }
            $batch = $this->batch($line);
            $batches[] = $this->format($batch);
            foreach (array_keys($totals) as $key) {
                $totals[$key] = $totals[$key]->plus($batch[$key]);
            }
        }

        $profit = $totals['sales']->minus($totals['cost_of_sales']);

        return [
            'purchase' => [
                'id' => $purchase->id,
                'number' => $purchase->number,
                'reference' => $purchase->reference(),
                'date' => $purchase->purchase_date->toDateString(),
                'supplier' => $purchase->supplier->name,
                'origin' => $purchase->origin,
            ],
            ...$this->format($totals),
            'profit' => $this->money($profit),
            'margin' => $this->margin($profit, $totals['sales']),
            'batches' => $batches,
        ];
    }

    /**
     * The figures of the batch one purchase line created.
     *
     * @return array<string, mixed>
     */
    private function batch(PurchaseLine $line): array
    {
        $received = BigDecimal::of($line->quantity)->multipliedBy($line->packaging->factor ?? '1');
        $unitCost = BigDecimal::of($line->final_unit_cost ?? '0');

        $sold = BigDecimal::zero();
        $sales = BigDecimal::zero();
        $cost = BigDecimal::zero();
        $taken = SaleLineBatch::query()->where('batch_id', $line->batch_id)
            ->whereHas('line.sale', fn ($q) => $q->whereNull('voided_at'))->with('line')->get();
        foreach ($taken as $part) {
            $quantity = BigDecimal::of($part->quantity);
            $base = BigDecimal::of($part->line->base_quantity);
            $sold = $sold->plus($quantity);
            $cost = $cost->plus($quantity->multipliedBy($part->unit_cost));
            if ($base->isPositive()) {
                $sales = $sales->plus(BigDecimal::of($part->line->net_amount)->multipliedBy($quantity)->dividedBy($base, 6, RoundingMode::HalfUp));
            }
        }

        $stock = BigDecimal::zero();
        foreach (StockBalance::query()->where('batch_id', $line->batch_id)->get() as $balance) {
            $stock = $stock->plus($balance->quantity);
        }

        $lost = BigDecimal::zero();
        $lostCost = BigDecimal::zero();
        foreach (Shrinkage::query()->where('batch_id', $line->batch_id)->whereNull('voided_at')->get() as $shrinkage) {
            $lost = $lost->plus($shrinkage->quantity);
            $lostCost = $lostCost->plus($shrinkage->total_cost);
        }

        return [
            'batch_id' => $line->batch_id,
            'product' => $line->product->name,
            'received_quantity' => $received,
            'invested' => $received->multipliedBy($unitCost),
            'sold_quantity' => $sold,
            'sales' => $sales,
            'cost_of_sales' => $cost,
            'stock_quantity' => $stock,
            'stock_value' => $stock->multipliedBy($unitCost),
            'lost_quantity' => $lost,
            'lost_cost' => $lostCost,
        ];
    }

    /**
     * @param  array<string, mixed>  $figures
     * @return array<string, mixed>
     */
    private function format(array $figures): array
    {
        $out = [];
        foreach ($figures as $key => $value) {
            if (! $value instanceof BigDecimal) {
                $out[$key] = $value;

                continue;
            }
            $quantity = str_ends_with($key, 'quantity');
            $out[$key] = $quantity
                ? (string) $value->toScale(Scale::QUANTITY, RoundingMode::HalfUp)
                : $this->money($value);
        }
        if (isset($figures['sales'], $figures['cost_of_sales'])) {
            $profit = $figures['sales']->minus($figures['cost_of_sales']);
            $out['profit'] = $this->money($profit);
            $out['margin'] = $this->margin($profit, $figures['sales']);
        }

        return $out;
    }

    private function money(BigDecimal $value): string
    {
        return (string) $value->toScale(Scale::TOTAL, RoundingMode::HalfUp);
    }

    /** Profit as a percent of sales; empty when nothing was sold. */
    private function margin(BigDecimal $profit, BigDecimal $sales): ?string
    {
        if (! $sales->isPositive()) {
            return null;
        }

        return (string) $profit->multipliedBy(100)->dividedBy($sales, 2, RoundingMode::HalfUp);
    }
}
