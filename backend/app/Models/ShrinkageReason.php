<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;

/**
 * Why goods were lost, such as expired or broken (ATB-7.4). Each project keeps its own list.
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 */
class ShrinkageReason extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['name'];

    protected function auditLogName(): string
    {
        return 'shrinkage_reasons';
    }
}
