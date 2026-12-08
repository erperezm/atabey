<?php

namespace App\Models;

use App\Accounting\AccountRole;
use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which account of the project does a job when operations are posted (ATB-16.2).
 *
 * @property int $id
 * @property int $project_id
 * @property AccountRole $role
 * @property int $account_id
 */
class AccountMapping extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['role', 'account_id'];

    protected function auditLogName(): string
    {
        return 'account_mappings';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['role' => AccountRole::class];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
