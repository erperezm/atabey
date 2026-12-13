<?php

namespace App\Models;

use App\Audit\Audited;
use App\Payments\PaymentMethod;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Goods a customer brought back from a sale, in pesos (ATB-8.4). The goods are back in their batch
 * and what the customer owed was reduced, or the money was handed back. It is a document of its
 * own: the sale it comes from keeps what it was.
 *
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property int $sale_id
 * @property int|null $customer_id
 * @property Carbon $returned_on
 * @property string $reason
 * @property numeric-string $subtotal Without ITBIS
 * @property numeric-string $itbis_total
 * @property numeric-string $total What the customer gets back, in all
 * @property numeric-string $cost_total Cost of the goods that went back into stock
 * @property numeric-string $balance_applied Taken off what the customer still owed on the sale
 * @property numeric-string $refunded Handed back in money
 * @property PaymentMethod|null $refund_method
 * @property int|null $created_by
 * @property-read Sale $sale
 * @property-read Customer|null $customer
 * @property-read User|null $creator
 * @property-read Collection<int, CustomerReturnLine> $lines
 */
class CustomerReturn extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = [
        'number', 'sale_id', 'customer_id', 'returned_on', 'reason', 'subtotal', 'itbis_total', 'total', 'cost_total',
        'balance_applied', 'refunded', 'refund_method',
    ];

    protected function auditLogName(): string
    {
        return 'customer_returns';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['returned_on' => 'date', 'refund_method' => PaymentMethod::class];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<CustomerReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(CustomerReturnLine::class)->orderBy('id');
    }
}
