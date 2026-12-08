<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;

/**
 * A group of products inside one project, used to filter and report (ATB-3.1).
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 */
class Category extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['name'];

    protected function auditLogName(): string
    {
        return 'categories';
    }
}
