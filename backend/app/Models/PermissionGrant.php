<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;

/**
 * A permission an admin gave one member of a project on top of their role (ATB-14.1).
 *
 * @property int $id
 * @property int $project_id
 * @property int $user_id
 * @property string $permission
 * @property int|null $granted_by
 */
class PermissionGrant extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['user_id', 'permission'];

    protected function auditLogName(): string
    {
        return 'permission_grants';
    }
}
