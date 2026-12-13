<?php

namespace App\Models;

use App\Accounting\AccountType;
use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An account of the project's chart of accounts (ATB-16.1). Every project keeps its own books.
 *
 * @property int $id
 * @property int $project_id
 * @property string $code Dominican style: 1 assets, 2 liabilities, 3 equity, 4 income, 5 costs, 6 expenses
 * @property string $name The name accountants in the country use (Spanish)
 * @property string|null $name_en English label for the English interface; null on accounts the admin adds
 * @property AccountType $type
 * @property int|null $parent_id The account this one is a sub-account of
 * @property bool $is_system Part of the catalog every project starts with: code and type are fixed
 * @property bool $active An inactive account keeps its history but receives no new entries
 */
class Account extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['code', 'name', 'name_en', 'type', 'parent_id', 'is_system', 'active'];

    protected function auditLogName(): string
    {
        return 'accounts';
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['type' => AccountType::class, 'is_system' => 'boolean', 'active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Account, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
