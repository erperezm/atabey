<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\CanBeVoided;
use App\Numbering\DocumentType;
use App\Payments\PaymentMethod;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Money received from a customer, in pesos (ATB-13.6). The one taken at the till when a cash sale
 * is processed has `sale_id`; a collection on credit invoices (ATB-11.2) has none and is applied
 * to them through its allocations.
 *
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property int|null $customer_id Empty: a walk-in customer
 * @property int|null $sale_id The cash sale it settled at the till
 * @property Carbon $paid_on
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property numeric-string $amount
 * @property string|null $note
 * @property int|null $created_by
 * @property-read Customer|null $customer
 * @property-read Sale|null $sale
 */
class CustomerPayment extends Model
{
    use Audited, BelongsToProject, CanBeVoided;

    /** @var list<string> */
    protected $fillable = ['number', 'customer_id', 'sale_id', 'paid_on', 'method', 'reference', 'amount', 'note'];

    protected function auditLogName(): string
    {
        return 'customer_payments';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['paid_on' => 'date', 'method' => PaymentMethod::class, 'voided_at' => 'datetime', 'number' => 'integer'];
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

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return HasMany<CustomerPaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(CustomerPaymentAllocation::class)->orderBy('id');
    }

    /** `PAY-000012`. */
    public function reference(): string
    {
        return DocumentType::Payment->reference($this->number);
    }
}
