<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\CanBeVoided;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Goods that left the stock without being sold: expired, broken, lost… (ATB-7.4). It keeps the
 * cost of what was lost at the time, so the shrinkage indicators do not move when costs change.
 *
 * @property int $id
 * @property int $project_id
 * @property int $batch_id
 * @property int $location_id
 * @property int $shrinkage_reason_id
 * @property numeric-string $quantity In the base unit of the product
 * @property numeric-string $unit_cost Cost of one base unit when it was lost, in pesos
 * @property numeric-string $total_cost Quantity times unit cost, in pesos
 * @property string|null $note
 * @property int|null $created_by
 * @property-read Batch $batch
 * @property-read Location $location
 * @property-read ShrinkageReason $reason
 * @property-read User|null $creator
 */
class Shrinkage extends Model
{
    use Audited, BelongsToProject, CanBeVoided;

    /** @var list<string> */
    protected $fillable = ['batch_id', 'location_id', 'shrinkage_reason_id', 'quantity', 'unit_cost', 'total_cost', 'note'];

    protected function auditLogName(): string
    {
        return 'shrinkages';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['voided_at' => 'datetime'];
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

    /** @return BelongsTo<ShrinkageReason, $this> */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(ShrinkageReason::class, 'shrinkage_reason_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
