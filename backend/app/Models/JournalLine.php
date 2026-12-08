<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A debit or a credit of an entry (ATB-16.3). Exactly one of the two is more than zero.
 *
 * @property int $id
 * @property int $project_id
 * @property int $journal_entry_id
 * @property int $account_id
 * @property numeric-string $debit
 * @property numeric-string $credit
 * @property-read Account $account
 */
class JournalLine extends Model
{
    use Audited, BelongsToProject;

    protected function auditLogName(): string
    {
        return 'journal_lines';
    }

    /** @var list<string> */
    protected $fillable = ['journal_entry_id', 'account_id', 'debit', 'credit'];

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
