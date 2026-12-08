<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One lot of a product that arrived together, with its own cost and expiry date (ATB-7.2).
 * How much of it is where is in the stock balances, not here.
 *
 * @property int $id
 * @property int $project_id
 * @property int $product_id
 * @property string|null $batch_number
 * @property Carbon|null $expiry_date
 * @property numeric-string $unit_cost Final cost of one base unit, in pesos
 * @property-read Product $product
 */
class Batch extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['product_id', 'batch_number', 'expiry_date', 'unit_cost'];

    protected function auditLogName(): string
    {
        return 'batches';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expiry_date' => 'date'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** A batch past its expiry date cannot be sold (ATB-7.5). */
    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->lt(Carbon::today());
    }
}
