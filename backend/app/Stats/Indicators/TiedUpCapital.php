<?php

namespace App\Stats\Indicators;

use App\Stats\Period;
use App\Stats\ProductFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * Indicator 3: tied-up capital (ATB-14.3). The value is what the stock of products with no sales
 * in the last 60 days (up to the end of the period) is worth, in pesos; each row also gives the
 * part of it that has not sold in 90 days. A product never sold counts from the day its first
 * batch came in, so a new purchase is not idle. Decision it supports: clear out, promote or stop buying.
 */
final class TiedUpCapital extends RowsIndicator
{
    public const IDLE_DAYS = 60;

    public const LONG_IDLE_DAYS = 90;

    public function __construct(private readonly ProductFigures $figures) {}

    public function key(): string
    {
        return 'tied_up_capital';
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
            ['key' => 'product', 'format' => 'text'], ['key' => 'last_sale', 'format' => 'date'],
            ['key' => 'idle_days', 'format' => 'number'], ['key' => 'stock_value', 'format' => 'money'], ['key' => 'idle_90_value', 'format' => 'money'],
        ];
    }

    protected function compute(Period $period): array
    {
        $products = $this->figures->products();
        $value = [];
        $since = [];
        foreach ($this->figures->stockAt($period->to) as $batch) {
            $value[$batch->product_id] = ($value[$batch->product_id] ?? BigDecimal::zero())
                ->plus(BigDecimal::of($batch->quantity)->multipliedBy($batch->unit_cost));
            $came = Carbon::parse($batch->batch_created)->startOfDay();
            $since[$batch->product_id] = isset($since[$batch->product_id]) && $since[$batch->product_id]->lt($came) ? $since[$batch->product_id] : $came;
        }
        $lastSale = $this->figures->lastSale($period->to);

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($value as $productId => $stockValue) {
            if (! isset($products[$productId])) {
                continue;
            }
            $reference = $lastSale[$productId] ?? $since[$productId];
            $idle = (int) $reference->diffInDays($period->to);
            if ($idle < self::IDLE_DAYS) {
                continue;
            }
            $total = $total->plus($stockValue);
            $rows[] = [
                'product' => $products[$productId]->name, 'last_sale' => isset($lastSale[$productId]) ? $lastSale[$productId]->toDateString() : null,
                'idle_days' => (string) $idle, 'stock_value' => (string) $stockValue->toScale(2, RoundingMode::HalfUp),
                'idle_90_value' => $idle >= self::LONG_IDLE_DAYS ? (string) $stockValue->toScale(2, RoundingMode::HalfUp) : '0.00',
            ];
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($b['stock_value'])->compareTo($a['stock_value']));

        return ['value' => (string) $total->toScale(2, RoundingMode::HalfUp), 'rows' => $rows];
    }
}
