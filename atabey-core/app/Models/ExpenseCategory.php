<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of general expense a project has, such as rent or electricity (ATB-5.8).
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 */
class ExpenseCategory extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['name'];

    protected function auditLogName(): string
    {
        return 'expense_categories';
    }
}
