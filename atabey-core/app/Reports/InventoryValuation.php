<?php

namespace App\Reports;

use App\Models\StockTransfer;
use App\Money\Scale;
use App\Stock\StockBalance;
use App\Stock\TransferStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Stock with its cost (ATB-12.2): per warehouse, product, batch and location, the goods in
 * transit between warehouses and the total of every warehouse and of the project, in pesos.
 *
 * A batch is valued at its own cost. Goods in transit belong to the warehouse they are going to.
 */
final class InventoryValuation
{
    /**
     * @return array{rows: list<array<string, mixed>>, warehouses: list<array<string, mixed>>, total: string}
     */
    public function for(?int $warehouseId = null, ?int $productId = null): array
    {
        $rows = [];
        $perWarehouse = [];

        $balances = StockBalance::query()->where('quantity', '>', 0)
            ->whereHas('location', fn ($q) => $q->when($warehouseId !== null, fn ($w) => $w->where('warehouse_id', $warehouseId)))
            ->whereHas('batch', fn ($q) => $q->when($productId !== null, fn ($b) => $b->where('product_id', $productId)))
            ->with(['batch.product', 'location.warehouse'])->get();
        foreach ($balances as $balance) {
            $warehouse = $balance->location->warehouse;
            $this->add($rows, $perWarehouse, $warehouse->id, $warehouse->name, [
                'product' => ['id' => $balance->batch->product_id, 'name' => $balance->batch->product->name],
                'batch' => ['id' => $balance->batch_id, 'number' => $balance->batch->batch_number],
                'location' => $balance->location->name,
                'in_transit' => false,
            ], $balance->quantity, $balance->batch->unit_cost);
        }

        $transfers = StockTransfer::query()->where('status', TransferStatus::InTransit->value)->whereNull('voided_at')
            ->when($warehouseId !== null, fn ($q) => $q->where('to_warehouse_id', $warehouseId))
            ->whereHas('batch', fn ($q) => $q->when($productId !== null, fn ($b) => $b->where('product_id', $productId)))
            ->with(['batch.product', 'toWarehouse'])->get();
        foreach ($transfers as $transfer) {
            $warehouse = $transfer->toWarehouse;
            if ($warehouse === null) {
                continue;
            }
            $this->add($rows, $perWarehouse, $warehouse->id, $warehouse->name, [
                'product' => ['id' => $transfer->batch->product_id, 'name' => $transfer->batch->product->name],
                'batch' => ['id' => $transfer->batch_id, 'number' => $transfer->batch->batch_number],
                'location' => null,
                'in_transit' => true,
            ], $transfer->quantity, $transfer->batch->unit_cost);
        }

        usort($rows, fn (array $a, array $b): int => [$a['warehouse']['name'], $a['product']['name'], $a['batch']['id'], (int) $a['in_transit']]
            <=> [$b['warehouse']['name'], $b['product']['name'], $b['batch']['id'], (int) $b['in_transit']]);

        $total = BigDecimal::zero();
        $warehouses = [];
        foreach ($perWarehouse as $id => $row) {
            $total = $total->plus($row['value']);
            $warehouses[] = ['id' => $id, 'name' => $row['name'], 'value' => $this->money($row['value']), 'in_transit' => $this->money($row['transit'])];
        }
        usort($warehouses, fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        return ['rows' => $rows, 'warehouses' => $warehouses, 'total' => $this->money($total)];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, array{name: string, value: BigDecimal, transit: BigDecimal}>  $perWarehouse
     * @param  array<string, mixed>  $what
     */
    private function add(array &$rows, array &$perWarehouse, int $warehouseId, string $warehouseName, array $what, string $quantity, string $unitCost): void
    {
        $value = BigDecimal::of($quantity)->multipliedBy($unitCost);
        $perWarehouse[$warehouseId] ??= ['name' => $warehouseName, 'value' => BigDecimal::zero(), 'transit' => BigDecimal::zero()];
        $perWarehouse[$warehouseId]['value'] = $perWarehouse[$warehouseId]['value']->plus($value);
        if ($what['in_transit']) {
            $perWarehouse[$warehouseId]['transit'] = $perWarehouse[$warehouseId]['transit']->plus($value);
        }
        $rows[] = ['warehouse' => ['id' => $warehouseId, 'name' => $warehouseName]] + $what + [
            'quantity' => (string) BigDecimal::of($quantity)->toScale(Scale::QUANTITY, RoundingMode::HalfUp),
            'unit_cost' => (string) BigDecimal::of($unitCost)->toScale(Scale::UNIT, RoundingMode::HalfUp),
            'value' => $this->money($value),
        ];
    }

    private function money(BigDecimal $value): string
    {
        return (string) $value->toScale(Scale::TOTAL, RoundingMode::HalfUp);
    }
}
