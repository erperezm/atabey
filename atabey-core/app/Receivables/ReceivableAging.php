<?php

namespace App\Receivables;

use App\Models\Sale;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;

/**
 * What customers owe grouped by how late it is (ATB-11.4): not yet due, 1-30, 31-60, 61-90 and
 * over 90 days past the due date. One row per customer; everything is in pesos.
 */
final class ReceivableAging
{
    public const BUCKETS = ['current', 'd1_30', 'd31_60', 'd61_90', 'd90_plus'];

    /**
     * @return array{as_of: string, rows: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function on(Carbon $asOf): array
    {
        $sales = Sale::query()->where('payment_type', 'credit')->whereNull('voided_at')->with('customer')->get();

        $rows = [];
        foreach ($sales as $sale) {
            $balance = $sale->balance();
            if (! $balance->isPositive() || $sale->customer === null || $sale->due_date === null) {
                continue;
            }
            $rows[$sale->customer_id] ??= $this->empty($sale->customer->name, $sale->customer_id);
            $bucket = $this->bucket($sale->due_date, $asOf);
            $rows[$sale->customer_id][$bucket] = $rows[$sale->customer_id][$bucket]->plus($balance);
            $rows[$sale->customer_id]['total'] = $rows[$sale->customer_id]['total']->plus($balance);
        }

        $totals = $this->empty(null, null);
        foreach ($rows as $row) {
            foreach ([...self::BUCKETS, 'total'] as $bucket) {
                $totals[$bucket] = $totals[$bucket]->plus($row[$bucket]);
            }
        }

        $rows = array_values($rows);
        usort($rows, fn (array $a, array $b): int => $a['customer']['name'] <=> $b['customer']['name']);

        return [
            'as_of' => $asOf->toDateString(),
            'rows' => array_map($this->format(...), $rows),
            'totals' => $this->format($totals),
        ];
    }

    private function bucket(Carbon $due, Carbon $asOf): string
    {
        $late = (int) $due->copy()->startOfDay()->diffInDays($asOf->copy()->startOfDay(), false);

        return match (true) {
            $late <= 0 => 'current',
            $late <= 30 => 'd1_30',
            $late <= 60 => 'd31_60',
            $late <= 90 => 'd61_90',
            default => 'd90_plus',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function empty(?string $name, ?int $customerId): array
    {
        $row = ['customer' => $customerId === null ? null : ['id' => $customerId, 'name' => $name], 'total' => BigDecimal::zero()];
        foreach (self::BUCKETS as $bucket) {
            $row[$bucket] = BigDecimal::zero();
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function format(array $row): array
    {
        foreach ([...self::BUCKETS, 'total'] as $bucket) {
            $row[$bucket] = (string) $row[$bucket]->toScale(2);
        }

        return $row;
    }
}
