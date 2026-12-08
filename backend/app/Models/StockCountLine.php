<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One batch in one location of a count: what the system had, what was counted (ATB-7.6). The
 * count and its lines both go to the audit log.
 *
 * @property int $id
 * @property int $project_id
 * @property int $stock_count_id
 * @property int $batch_id
 * @property int $location_id
 * @property numeric-string $system_quantity
 * @property numeric-string $counted_quantity
 * @property numeric-string $unit_cost
 * @property numeric-string $difference_cost Negative when goods were missing
 * @property-read Batch $batch
 * @property-read Location $location
 */
class StockCountLine extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['batch_id', 'location_id', 'system_quantity', 'counted_quantity', 'unit_cost', 'difference_cost'];

    protected function auditLogName(): string
    {
        return 'stock_count_lines';
    }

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
