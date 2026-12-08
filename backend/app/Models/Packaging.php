<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One way a product is packed, such as a box of 10 bottles (ATB-3.6). The product's own unit is
 * the base unit; a packaging says how many of it fit in one package.
 *
 * @property int $id
 * @property int $project_id
 * @property int $product_id
 * @property string $name
 * @property numeric-string $factor Base units in one package
 * @property numeric-string|null $sale_price Own price in pesos; null means unit price x factor
 */
class Packaging extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['name', 'factor', 'sale_price'];

    protected function auditLogName(): string
    {
        return 'packagings';
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
