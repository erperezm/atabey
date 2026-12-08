<?php

namespace App\Models;

use App\Accounting\DefaultChart;
use App\Accounting\MappedAccounts;
use App\Audit\Audited;
use App\Expenses\DefaultExpenseCategories;
use App\Money\Currency;
use App\Parties\InternalCustomer;
use App\Projects\PermissionSync;
use App\Projects\ProfitMethod;
use App\Projects\ProjectRole;
use App\Projects\ProrationMethod;
use App\Shrinkage\DefaultShrinkageReasons;
use App\Warehouse\DefaultLocation;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property string|null $tax_id
 * @property string|null $address
 * @property Currency $base_currency
 * @property Carbon|null $archived_at
 * @property ProfitMethod $profit_method
 * @property numeric-string $profit_percent
 * @property numeric-string $itbis_rate
 * @property bool $prices_include_itbis
 * @property ProrationMethod $proration_method
 * @property int $expiry_warning_days
 *
 * An independent business unit. Every business record belongs to exactly one project
 * (ADR 0007); people reach it only through a membership.
 */
#[Fillable(['name', 'description', 'tax_id', 'address', 'base_currency'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use Audited, HasFactory;

    protected static function booted(): void
    {
        // A new project gets its three roles with their permissions (ATB-2.4).
        static::created(function (Project $project): void {
            app(PermissionSync::class)->project($project);
            // ...and the customer for what the business consumes itself (ATB-4.3).
            app(InternalCustomer::class)->ensureFor($project);
            // ...and the main warehouse, with its general location, where goods are kept (ATB-7.1).
            app(DefaultLocation::class)->ensureFor($project);
            // ...and the chart of accounts of its books (ATB-16.1).
            app(DefaultChart::class)->ensureFor($project);
            // ...and each job of the books pointed at its standard account (ATB-16.2).
            app(MappedAccounts::class)->ensureDefaultsFor($project);
            // ...and the usual expense categories (ATB-5.8).
            app(DefaultExpenseCategories::class)->ensureFor($project);
            // ...and the usual reasons for losing goods (ATB-7.4).
            app(DefaultShrinkageReasons::class)->ensureFor($project);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_currency' => Currency::class,
            'archived_at' => 'datetime',
            'profit_method' => ProfitMethod::class,
            'profit_percent' => 'decimal:2',
            'itbis_rate' => 'decimal:2',
            'prices_include_itbis' => 'boolean',
            'proration_method' => ProrationMethod::class,
            'expiry_warning_days' => 'integer',
        ];
    }

    /** Archived projects are read-only and hidden from the project selector. */
    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Projects that are not archived.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /** Role of the user in this project, or null when they are not a member. */
    public function roleOf(User $user): ?ProjectRole
    {
        $role = $this->members()->whereKey($user->getKey())->value('project_user.role');

        return $role === null ? null : ProjectRole::from($role);
    }
}
