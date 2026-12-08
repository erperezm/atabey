<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One product on a purchase (ATB-5.1): how much, at what cost, in which batch, and where it goes.
 *
 * @property int $id
 * @property int $project_id
 * @property int $purchase_id
 * @property int $position
 * @property int $product_id
 * @property int|null $packaging_id
 * @property numeric-string $quantity In packages, or in base units when there is no packaging
 * @property numeric-string|null $expected_quantity What the supplier's invoice says, in the same unit as the quantity
 * @property numeric-string $unit_cost Per package (or base unit), in the purchase's currency
 * @property string|null $batch_number
 * @property Carbon|null $expiry_date
 * @property int $location_id
 * @property int|null $batch_id The batch confirming created
 * @property numeric-string|null $final_unit_cost Pesos per base unit, expenses included
 * @property numeric-string|null $suggested_price Pesos per base unit, before ITBIS
 * @property numeric-string|null $expected_margin Percent of the suggested price that is profit
 * @property numeric-string|null $proration_percent Share of the expenses, for the manual method
 * @property-read Product $product
 * @property-read Packaging|null $packaging
 * @property-read Location $location
 */
class PurchaseLine extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = [
        'position', 'product_id', 'packaging_id', 'quantity', 'expected_quantity', 'unit_cost', 'batch_number',
        'expiry_date', 'location_id', 'proration_percent',
        'batch_id', 'final_unit_cost', 'suggested_price', 'expected_margin',
    ];

    protected function auditLogName(): string
    {
        return 'purchase_lines';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expiry_date' => 'date', 'position' => 'integer'];
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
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

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
