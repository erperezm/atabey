<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\CanBeVoided;
use App\Projects\BelongsToProject;
use App\Stock\TransferStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A batch moved from one location to another inside a warehouse (ATB-7.3). It keeps who did it,
 * when and why; the stock itself moves through the ledger.
 *
 * @property int $id
 * @property int $project_id
 * @property int $batch_id
 * @property int $from_location_id
 * @property int|null $to_location_id Empty while the goods are in transit
 * @property TransferStatus $status
 * @property int|null $to_warehouse_id
 * @property numeric-string $quantity In the base unit of the product
 * @property string|null $note
 * @property int|null $created_by
 * @property Carbon|null $received_at
 * @property int|null $received_by
 * @property-read Batch $batch
 * @property-read Location $from
 * @property-read Location|null $to
 * @property-read Warehouse|null $toWarehouse
 * @property-read User|null $receiver
 * @property-read User|null $creator
 */
class StockTransfer extends Model
{
    use Audited, BelongsToProject, CanBeVoided;

    /** @var list<string> */
    protected $fillable = ['batch_id', 'from_location_id', 'to_location_id', 'to_warehouse_id', 'quantity', 'status', 'note'];

    protected function auditLogName(): string
    {
        return 'stock_transfers';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => TransferStatus::class, 'received_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    /** @return BelongsTo<Location, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
