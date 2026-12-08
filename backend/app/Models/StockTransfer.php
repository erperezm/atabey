<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A batch moved from one location to another inside a warehouse (ATB-7.3). It keeps who did it,
 * when and why; the stock itself moves through the ledger.
 *
 * @property int $id
 * @property int $project_id
 * @property int $batch_id
 * @property int $from_location_id
 * @property int $to_location_id
 * @property numeric-string $quantity In the base unit of the product
 * @property string|null $note
 * @property int|null $created_by
 * @property-read Batch $batch
 * @property-read Location $from
 * @property-read Location $to
 * @property-read User|null $creator
 */
class StockTransfer extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['batch_id', 'from_location_id', 'to_location_id', 'quantity', 'note'];

    protected function auditLogName(): string
    {
        return 'stock_transfers';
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
}
