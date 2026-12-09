<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of a batch, from which location, a sale line took (ATB-8.2).
 *
 * @property int $id
 * @property int $project_id
 * @property int $sale_line_id
 * @property int $batch_id
 * @property int $location_id
 * @property numeric-string $quantity In base units
 * @property numeric-string $returned_quantity How much of it came back in customer returns (ATB-8.4)
 * @property numeric-string $unit_cost Cost of one base unit of the batch when it was sold
 * @property-read SaleLine $line
 * @property-read Batch $batch
 * @property-read Location $location
 */
class SaleLineBatch extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['batch_id', 'location_id', 'quantity', 'unit_cost'];

    protected function auditLogName(): string
    {
        return 'sale_line_batches';
    }

    /** @return BelongsTo<SaleLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(SaleLine::class, 'sale_line_id');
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
