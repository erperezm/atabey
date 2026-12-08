<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One product of a sale, with the money worked out and the batches it took (ATB-8.1, ATB-8.2).
 *
 * @property int $id
 * @property int $project_id
 * @property int $sale_id
 * @property int $position
 * @property int $product_id
 * @property int|null $packaging_id
 * @property numeric-string $quantity In packages, or in base units without packaging
 * @property numeric-string $base_quantity In base units
 * @property numeric-string $unit_price As the project publishes it, per package or base unit
 * @property numeric-string $discount_percent
 * @property numeric-string $itbis_rate
 * @property numeric-string $discount_amount
 * @property numeric-string $net_amount Without ITBIS, after the discount
 * @property numeric-string $itbis_amount
 * @property numeric-string $total
 * @property numeric-string $cost Cost of the goods sold
 * @property-read Product $product
 * @property-read Packaging|null $packaging
 * @property-read Collection<int, SaleLineBatch> $batches
 */
class SaleLine extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = [
        'position', 'product_id', 'packaging_id', 'quantity', 'base_quantity', 'unit_price', 'discount_percent',
        'itbis_rate', 'discount_amount', 'net_amount', 'itbis_amount', 'total', 'cost',
    ];

    protected function auditLogName(): string
    {
        return 'sale_lines';
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<Packaging, $this> */
    public function packaging(): BelongsTo
    {
        return $this->belongsTo(Packaging::class);
    }

    /** @return HasMany<SaleLineBatch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(SaleLineBatch::class)->orderBy('id');
    }
}
