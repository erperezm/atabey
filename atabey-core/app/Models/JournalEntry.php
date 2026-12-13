<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One balanced entry of the books (ATB-16.3): the debits and credits an operation caused. Entries
 * are never changed or deleted. Undoing an operation adds a mirror entry that reverses the first
 * (ATB-16.5), so the history of the books is complete.
 *
 * @property int $id
 * @property int $project_id
 * @property Carbon $entry_date
 * @property string $source_type The kind of document that caused it, such as `sale`
 * @property int $source_id
 * @property string $description
 * @property int|null $reverses_id The entry this one mirrors
 * @property int|null $created_by
 * @property-read Collection<int, JournalLine> $lines
 */
class JournalEntry extends Model
{
    use Audited, BelongsToProject;

    protected function auditLogName(): string
    {
        return 'journal_entries';
    }

    /** @var list<string> */
    protected $fillable = ['entry_date', 'source_type', 'source_id', 'description', 'reverses_id', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['entry_date' => 'date'];
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /**
     * The entry that undid this one, if any.
     *
     * @return HasOne<JournalEntry, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }
}
