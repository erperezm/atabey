<?php

namespace App\Stats\Indicators;

use App\Stats\Period;
use App\Stats\ProductFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * Indicator 4: value at risk of expiring (ATB-14.3). A projection: at the pace the product sold in
 * the period, how much of each batch will not be sold before its expiry date. Batches are sold
 * first-expiring-first, so a batch only gets the sales left after the ones that expire before it.
 * The value is the cost of that quantity, in pesos; a batch already expired is lost in full.
 * Decision it supports: discount or move that batch now.
 */
final class ExpiryRisk extends RowsIndicator
{
    public function __construct(private readonly ProductFigures $figures) {}

    public function key(): string
    {
        return 'expiry_risk';
    }

    public function format(): string
    {
        return 'money';
    }

    public function higherIsBetter(): ?bool
    {
        return false;
    }

    protected function columns(): array
    {
        return [
            ['key' => 'product', 'format' => 'text'], ['key' => 'batch', 'format' => 'text'], ['key' => 'expiry_date', 'format' => 'date'],
            ['key' => 'stock', 'format' => 'number'], ['key' => 'at_risk', 'format' => 'number'], ['key' => 'at_risk_value', 'format' => 'money'],
        ];
    }

    protected function compute(Period $period): array
    {
        $products = $this->figures->products();
        $sold = $this->figures->sold($period);
        $byProduct = [];
        foreach ($this->figures->stockAt($period->to) as $batch) {
            if ($batch->expiry_date !== null) {
                $byProduct[$batch->product_id][] = $batch;
            }
        }

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($byProduct as $productId => $batches) {
            if (! isset($products[$productId])) {
                continue;
            }
            usort($batches, fn (object $a, object $b): int => [$a->expiry_date, $a->batch_id] <=> [$b->expiry_date, $b->batch_id]);
            $perDay = BigDecimal::of($sold[$productId]['quantity'] ?? '0')->dividedBy($period->days(), 6, RoundingMode::HalfUp);
            $soldSoFar = BigDecimal::zero(); // What the batches that expire before this one are expected to sell.
            foreach ($batches as $batch) {
                $stock = BigDecimal::of($batch->quantity);
                $daysLeft = max(0, (int) $period->to->diffInDays(Carbon::parse($batch->expiry_date)->startOfDay(), false));
                // What the product sells until this batch expires, minus what the earlier batches take.
                $sells = $perDay->multipliedBy($daysLeft)->minus($soldSoFar);
                $sells = $sells->isNegative() ? BigDecimal::zero() : ($sells->isGreaterThan($stock) ? $stock : $sells);
                $risk = $stock->minus($sells)->toScale(3, RoundingMode::HalfUp);
                $soldSoFar = $soldSoFar->plus($sells);
                if (! $risk->isPositive()) {
                    continue;
                }
                $value = $risk->multipliedBy($batch->unit_cost)->toScale(2, RoundingMode::HalfUp);
                $total = $total->plus($value);
                $rows[] = [
                    'product' => $products[$productId]->name, 'batch' => $batch->batch_number, 'expiry_date' => $batch->expiry_date,
                    'stock' => (string) $stock->toScale(3, RoundingMode::HalfUp), 'at_risk' => (string) $risk, 'at_risk_value' => (string) $value,
                ];
            }
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($b['at_risk_value'])->compareTo($a['at_risk_value']));

        return ['value' => (string) $total->toScale(2, RoundingMode::HalfUp), 'rows' => $rows];
    }
}
