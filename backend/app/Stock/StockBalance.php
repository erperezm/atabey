<?php

namespace App\Stock;

use App\Models\Batch;
use App\Models\Location;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of a batch one location holds. Changed only by {@see StockLedger}, together with a
 * movement; the movements are the record of change, so this model is not audited on its own.
 *
 * @property int $id
 * @property int $project_id
 * @property int $batch_id
 * @property int $location_id
 * @property numeric-string $quantity In base units
 * @property-read Batch $batch
 * @property-read Location $location
 */
class StockBalance extends Model
{
    use BelongsToProject;

    protected $table = 'stock_balances';

    /** @var list<string> */
    protected $fillable = ['batch_id', 'location_id', 'quantity'];

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
