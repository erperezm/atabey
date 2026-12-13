<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A kind of general expense a project has, such as rent or electricity (ATB-5.8).
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property int|null $account_id The expense account it posts to; empty means general expenses
 */
class ExpenseCategory extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['name', 'account_id'];

    protected function auditLogName(): string
    {
        return 'expense_categories';
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
