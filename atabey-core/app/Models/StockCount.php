<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A physical count of one warehouse that adjusted the stock to what was counted (ATB-7.6).
 *
 * @property int $id
 * @property int $project_id
 * @property int $warehouse_id
 * @property string $reason
 * @property int|null $created_by
 * @property-read Warehouse $warehouse
 * @property-read User|null $creator
 * @property-read Collection<int, StockCountLine> $lines
 */
class StockCount extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['warehouse_id', 'reason'];

    protected function auditLogName(): string
    {
        return 'stock_counts';
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<StockCountLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class)->orderBy('id');
    }
}
