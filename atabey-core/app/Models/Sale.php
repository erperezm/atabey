<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\CanBeCorrected;
use App\Models\Concerns\CanBeVoided;
use App\Projects\BelongsToProject;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An invoice of goods sold, in pesos (ATB-8.1). It is created already processed: stock left, cost
 * and profit stored. Everything is kept as it was worked out on the day.
 *
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property string $idempotency_key
 * @property int|null $customer_id Empty: a walk-in customer
 * @property int $seller_id
 * @property int $warehouse_id
 * @property Carbon $sold_on
 * @property string $payment_type
 * @property Carbon|null $due_date Credit sales: when the rest falls due
 * @property numeric-string $amount_paid
 * @property string|null $note
 * @property numeric-string $subtotal Without ITBIS, after discounts
 * @property numeric-string $discount_total
 * @property numeric-string $itbis_total
 * @property numeric-string $total
 * @property numeric-string $cost_total
 * @property numeric-string $profit_total
 * @property int|null $created_by
 * @property-read Customer|null $customer
 * @property-read User $seller
 * @property-read Warehouse $warehouse
 * @property-read Collection<int, SaleLine> $lines
 */
class Sale extends Model
{
    use Audited, BelongsToProject, CanBeCorrected, CanBeVoided;

    /** @var array<string, mixed> */
    protected $attributes = ['amount_paid' => '0.00'];

    /** @var list<string> */
    protected $fillable = [
        'number', 'idempotency_key', 'customer_id', 'seller_id', 'warehouse_id', 'sold_on', 'payment_type', 'due_date', 'note',
        'subtotal', 'discount_total', 'itbis_total', 'total', 'cost_total', 'profit_total',
    ];

    protected function auditLogName(): string
    {
        return 'sales';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sold_on' => 'date', 'due_date' => 'date', 'voided_at' => 'datetime', 'corrected_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return HasMany<SaleLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class)->orderBy('position');
    }

    /** What the customer still owes on the sale. */
    public function balance(): BigDecimal
    {
        return BigDecimal::of($this->total)->minus($this->amount_paid)->toScale(2);
    }
}
