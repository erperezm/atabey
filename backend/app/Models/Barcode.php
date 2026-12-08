<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A barcode that identifies a product and how it is packed (ATB-3.7). Without a packaging it
 * is the barcode of one base unit; with one, of that box or pallet.
 *
 * @property int $id
 * @property int $project_id
 * @property int $product_id
 * @property int|null $packaging_id
 * @property string $code
 */
class Barcode extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['code', 'packaging_id'];

    protected function auditLogName(): string
    {
        return 'barcodes';
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Packaging, $this>
     */
    public function packaging(): BelongsTo
    {
        return $this->belongsTo(Packaging::class);
    }
}
