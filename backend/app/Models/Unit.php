<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;

/**
 * A unit of measure inside one project, such as bag, liter or kg (ATB-3.2). Products point to
 * one as their base unit so quantities are always recorded in something defined.
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property string $symbol
 */
class Unit extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['name', 'symbol'];

    protected function auditLogName(): string
    {
        return 'units';
    }
}
