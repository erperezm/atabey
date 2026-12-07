<?php

namespace Tests\Support;

use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Minimal project-scoped model used to test the isolation machinery.
 *
 * @property int $project_id
 */
#[Fillable(['code', 'name', 'parent_id'])]
class Widget extends Model
{
    use BelongsToProject;

    protected $table = 'isolation_widgets';
}
