<?php

namespace App\Stock;

use App\Models\Batch;
use App\Models\Location;
use App\Models\User;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of the stock ledger (ATB-7.2): never edited, never deleted. It is itself the record
 * of what happened, so it is not part of the audit log.
 *
 * @property int $id
 * @property int $project_id
 * @property int $batch_id
 * @property int $location_id
 * @property MovementType $type
 * @property numeric-string $quantity Signed, in base units
 * @property numeric-string $balance_after
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string|null $note
 * @property int|null $created_by
 * @property Carbon $created_at
 */
class StockMovement extends Model
{
    use BelongsToProject;

    protected $table = 'stock_movements';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'batch_id', 'location_id', 'type', 'quantity', 'balance_after',
        'source_type', 'source_id', 'note', 'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => MovementType::class, 'created_at' => 'datetime'];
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

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
