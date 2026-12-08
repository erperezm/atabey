<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;

/**
 * A place inside the project's warehouse where batches are kept (ATB-7.1).
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property string|null $description
 * @property bool $is_default The "General" location every project starts with
 * @property bool $active
 */
class Location extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['name', 'description', 'is_default', 'active'];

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
