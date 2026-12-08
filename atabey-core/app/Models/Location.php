<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A place inside a warehouse where batches are kept (ATB-7.1).
 *
 * @property int $id
 * @property int $project_id
 * @property int $warehouse_id
 * @property string $name
 * @property string|null $description
 * @property bool $is_default The "General" location every warehouse starts with
 * @property bool $active
 * @property-read Warehouse $warehouse
 */
class Location extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['warehouse_id', 'name', 'description', 'is_default', 'active'];

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    protected function auditLogName(): string
    {
        return 'locations';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'active' => 'boolean'];
    }
}
