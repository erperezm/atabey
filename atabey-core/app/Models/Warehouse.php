<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use App\Warehouse\DefaultLocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place where a project keeps goods, with its own locations (ATB-7.1). A project can have
 * several and move stock between them.
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property string|null $description
 * @property bool $is_default The warehouse every project starts with
 * @property bool $active
 */
class Warehouse extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['name', 'description', 'is_default', 'active'];

    protected static function booted(): void
    {
        // Every warehouse starts with its own general location.
        static::created(fn (Warehouse $warehouse) => app(DefaultLocation::class)->inWarehouse($warehouse));
    }

    protected function auditLogName(): string
    {
        return 'warehouses';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'active' => 'boolean'];
    }

    /**
     * @return HasMany<Location, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }
}
