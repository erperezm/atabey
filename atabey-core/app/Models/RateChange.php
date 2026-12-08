<?php

namespace App\Models;

use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One entry of the history of the daily rate: who set or changed it, and from what to what
 * (ATB-2.7). Entries are only ever added.
 *
 * @property int $id
 * @property int $project_id
 * @property Carbon $rate_date
 * @property numeric-string|null $old_rate
 * @property numeric-string $new_rate
 * @property int|null $changed_by
 * @property Carbon $created_at
 */
class RateChange extends Model
{
    use BelongsToProject;

    protected $table = 'exchange_rate_changes';

    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['rate_date' => 'date:Y-m-d', 'created_at' => 'datetime'];
    }
}
