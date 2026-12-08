<?php

namespace App\Sales;

use App\Models\Batch;
use App\Models\Location;
use App\Stock\StockBalance;
use Brick\Math\BigDecimal;

/**
 * The stock a sale can still take from, kept in memory while its lines are worked out. Taking
 * from it for one line lowers what the next line can see, so two lines of the same product never
 * count the same unit twice. Batches already past their expiry date are never offered.
 */
final class StockPool
{
    /** @var array<string, array{balance: StockBalance, batch: Batch, location: Location}> */
    private array $rows = [];

    /** @var array<string, BigDecimal> */
    private array $taken = [];

    /** @param  list<array{balance: StockBalance, batch: Batch, location: Location}>  $rows */
    public function __construct(array $rows)
    {
        foreach ($rows as $row) {
            $this->rows[$this->key($row['batch']->id, $row['location']->id)] = $row;
        }
    }

    /**
     * @return array{balance: StockBalance, batch: Batch, location: Location}|null
     */
    public function find(int $productId, int $batchId, int $locationId): ?array
    {
        $row = $this->rows[$this->key($batchId, $locationId)] ?? null;

        return $row !== null && $row['batch']->product_id === $productId ? $row : null;
    }

    /**
     * What is left of a balance after what this sale already took.
     *
     * @param  array{balance: StockBalance, batch: Batch, location: Location}  $row
     */
    public function available(array $row): BigDecimal
    {
        $key = $this->key($row['batch']->id, $row['location']->id);

        return BigDecimal::of($row['balance']->quantity)->minus($this->taken[$key] ?? BigDecimal::zero());
    }

    /** @param  array{balance: StockBalance, batch: Batch, location: Location}  $row */
    public function take(array $row, BigDecimal $quantity): void
    {
        $key = $this->key($row['batch']->id, $row['location']->id);
        $this->taken[$key] = ($this->taken[$key] ?? BigDecimal::zero())->plus($quantity);
    }

    /**
     * The sellable balances of a product, those that expire first at the front; goods without an
     * expiry date go last, then the oldest batch, then the lowest location.
     *
     * @return list<array{balance: StockBalance, batch: Batch, location: Location}>
     */
    public function firstExpiringFirst(int $productId): array
    {
        $rows = array_filter(
            $this->rows,
            fn (array $row): bool => $row['batch']->product_id === $productId
                && ! $row['batch']->isExpired() && $this->available($row)->isPositive(),
        );

        usort($rows, fn (array $a, array $b): int => [
            $a['batch']->expiry_date === null ? 1 : 0, $a['batch']->expiry_date?->toDateString() ?? '', $a['batch']->id, $a['location']->id,
        ] <=> [
            $b['batch']->expiry_date === null ? 1 : 0, $b['batch']->expiry_date?->toDateString() ?? '', $b['batch']->id, $b['location']->id,
        ]);

        return $rows;
    }

    private function key(int $batchId, int $locationId): string
    {
        return "{$batchId}:{$locationId}";
    }
}
