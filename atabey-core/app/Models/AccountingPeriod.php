<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A month of the books the admin declared closed (ATB-16.6). While it is closed nothing can be
 * posted or undone with a date inside it. Closing and reopening are kept in the audit log.
 *
 * @property int $id
 * @property int $project_id
 * @property string $month YYYY-MM
 * @property Carbon $closed_at
 * @property int|null $closed_by
 */
class AccountingPeriod extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['month', 'closed_by'];

    protected function auditLogName(): string
    {
        return 'accounting_periods';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }
}
