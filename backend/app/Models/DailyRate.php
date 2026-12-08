<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The USD rate of one day in one project (ATB-2.7). Documents copy the value they use, so
 * changing a row here never alters a document that already exists.
 *
 * @property int $id
 * @property int $project_id
 * @property Carbon $rate_date
 * @property numeric-string $dop_per_usd
 * @property int|null $set_by
 */
class DailyRate extends Model
{
    use Audited, BelongsToProject;

    protected $table = 'exchange_rates';

    /** @var list<string> */
    protected $guarded = [];

    protected function auditLogName(): string
    {
        return 'exchange_rates';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['rate_date' => 'date:Y-m-d'];
    }
}
