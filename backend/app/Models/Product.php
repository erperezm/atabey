<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Something a project buys, stores and sells (ATB-3.3).
 *
 * A product that was ever used is deactivated, not deleted. Deleting is soft: the row stays so
 * the code can never be given to another product.
 *
 * @property int $id
 * @property int $project_id
 * @property string $code
 * @property string $name
 * @property int $category_id
 * @property int $unit_id
 * @property numeric-string|null $weight_per_unit Kilograms of one unit
 * @property bool $itbis_applies
 * @property bool $tracks_expiry
 * @property numeric-string $min_stock
 * @property numeric-string|null $profit_percent Null: the project's default applies
 * @property numeric-string|null $sale_price Price of one base unit as the project publishes it
 * @property bool $active
 * @property string|null $photo_path Where the photo is kept, empty without one
 * @property-read Category $category
 * @property-read Unit $unit
 * @property-read Collection<int, Packaging> $packagings
 */
class Product extends Model
{
    use Audited, BelongsToProject, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'code', 'name', 'category_id', 'unit_id', 'weight_per_unit', 'itbis_applies',
        'tracks_expiry', 'min_stock', 'profit_percent', 'sale_price', 'active',
    ];

    protected function auditLogName(): string
    {
        return 'products';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['itbis_applies' => 'boolean', 'tracks_expiry' => 'boolean', 'active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<Packaging, $this>
     */
    public function packagings(): HasMany
    {
        return $this->hasMany(Packaging::class)->orderBy('factor');
    }

    /**
     * @return HasMany<Barcode, $this>
     */
    public function barcodes(): HasMany
    {
        return $this->hasMany(Barcode::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
