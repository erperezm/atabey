<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\CanBeVoided;
use App\Numbering\DocumentType;
use App\Payments\PaymentMethod;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Money paid to a supplier and applied to its debts (ATB-10.2).
 *
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property int $supplier_id
 * @property Carbon $paid_on
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property string $currency
 * @property numeric-string $exchange_rate Pesos per dollar of the payment day; 1 when no dollars are involved
 * @property numeric-string $amount In the currency of the payment
 * @property numeric-string $amount_dop In pesos
 * @property string|null $note
 * @property int|null $created_by
 * @property-read Supplier $supplier
 * @property-read User|null $creator
 * @property-read Collection<int, SupplierPaymentAllocation> $allocations
 */
class SupplierPayment extends Model
{
    use Audited, BelongsToProject, CanBeVoided;

    /** @var list<string> */
    protected $fillable = [
        'number', 'supplier_id', 'paid_on', 'method', 'reference', 'currency', 'exchange_rate',
        'amount', 'amount_dop', 'note',
    ];

    protected function auditLogName(): string
    {
        return 'supplier_payments';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paid_on' => 'date',
            'method' => PaymentMethod::class,
            'voided_at' => 'datetime',
            'number' => 'integer',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<SupplierPaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class)->orderBy('id');
    }

    /** `SPY-000012`. */
    public function reference(): string
    {
        return DocumentType::SupplierPayment->reference($this->number);
    }
}
