<?php

namespace App\Payables;

use App\Models\Payable;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;

/**
 * What is owed grouped by how late it is (ATB-10.4): not yet due, 1-30, 31-60, 61-90 and over 90
 * days past the due date. Totals are kept per supplier and currency, never mixed.
 */
final class PayableAging
{
    public const BUCKETS = ['current', 'd1_30', 'd31_60', 'd61_90', 'd90_plus'];

    /**
     * @return array{as_of: string, rows: list<array<string, mixed>>, totals: list<array<string, mixed>>}
     */
    public function on(Carbon $asOf): array
    {
        $payables = Payable::query()->where('status', PayableStatus::Open->value)->with('supplier')->get();

        $rows = [];
        foreach ($payables as $payable) {
            $balance = $payable->balance();
            if (! $balance->isPositive()) {
                continue;
            }
            $key = $payable->supplier_id.'|'.$payable->currency;
            $rows[$key] ??= $this->empty($payable->supplier->name, $payable->supplier_id, $payable->currency);
            $this->add($rows[$key], $this->bucket($payable->due_date, $asOf), $balance);
        }

        $totals = [];
        foreach ($rows as $row) {
            $totals[$row['currency']] ??= $this->empty(null, null, $row['currency']);
            foreach ([...self::BUCKETS, 'total'] as $bucket) {
                $totals[$row['currency']][$bucket] = $totals[$row['currency']][$bucket]->plus($row[$bucket]);
            }
        }

        $rows = array_values($rows);
        usort($rows, fn (array $a, array $b): int => [$a['supplier']['name'], $a['currency']] <=> [$b['supplier']['name'], $b['currency']]);

        return [
            'as_of' => $asOf->toDateString(),
            'rows' => array_map($this->format(...), $rows),
            'totals' => array_map($this->format(...), array_values($totals)),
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
    private function empty(?string $name, ?int $supplierId, string $currency): array
    {
        $row = ['supplier' => $supplierId === null ? null : ['id' => $supplierId, 'name' => $name], 'currency' => $currency, 'total' => BigDecimal::zero()];
        foreach (self::BUCKETS as $bucket) {
            $row[$bucket] = BigDecimal::zero();
        }

        return $row;
    }

    /** @param array<string, mixed> $row */
    private function add(array &$row, string $bucket, BigDecimal $amount): void
    {
        $row[$bucket] = $row[$bucket]->plus($amount);
        $row['total'] = $row['total']->plus($amount);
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
