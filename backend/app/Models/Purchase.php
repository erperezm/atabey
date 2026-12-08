<?php

namespace App\Models;

use App\Audit\Audited;
use App\Expenses\PaymentTerms;
use App\Models\Concerns\CanBeCorrected;
use App\Models\Concerns\CanBeVoided;
use App\Money\Currency;
use App\Money\Money;
use App\Money\Scale;
use App\Numbering\DocumentType;
use App\Projects\BelongsToProject;
use App\Projects\ProrationMethod;
use App\Purchasing\PurchaseKind;
use App\Purchasing\PurchaseStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What arrived from a supplier (ATB-5.1): a header and its lines. A draft does not touch
 * inventory; confirming it does (ATB-5.5).
 *
 * @property int $id
 * @property int $project_id
 * @property PurchaseStatus $status
 * @property int|null $number Handed out when it is confirmed
 * @property Carbon $purchase_date
 * @property int $supplier_id
 * @property string|null $supplier_invoice
 * @property PurchaseKind $kind
 * @property PaymentTerms $payment_terms
 * @property Carbon|null $due_date
 * @property string|null $origin
 * @property ProrationMethod $proration_method How the expenses are shared among the lines
 * @property string $currency
 * @property numeric-string $exchange_rate
 * @property bool $rate_overridden An admin set this rate by hand (ATB-5.2)
 * @property int|null $created_by
 * @property Carbon|null $confirmed_at
 * @property-read Supplier $supplier
 * @property-read User|null $creator
 * @property-read Collection<int, PurchaseLine> $lines
 * @property-read Collection<int, PurchaseExpense> $expenses
 */
class Purchase extends Model
{
    use Audited, BelongsToProject, CanBeCorrected, CanBeVoided;

    /** @var list<string> */
    protected $fillable = [
        'purchase_date', 'supplier_id', 'supplier_invoice', 'kind', 'payment_terms', 'due_date',
        'origin', 'proration_method', 'currency', 'exchange_rate', 'rate_overridden',
    ];

    protected function auditLogName(): string
    {
        return 'purchases';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PurchaseStatus::class,
            'kind' => PurchaseKind::class,
            'proration_method' => ProrationMethod::class,
            'payment_terms' => PaymentTerms::class,
            'purchase_date' => 'date',
            'rate_overridden' => 'boolean',
            'due_date' => 'date',
            'confirmed_at' => 'datetime',
            'voided_at' => 'datetime',
            'corrected_at' => 'datetime',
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

    /** @return HasMany<PurchaseLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class)->orderBy('position');
    }

    /** @return HasMany<PurchaseExpense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(PurchaseExpense::class)->orderBy('position');
    }

    /** The number of the supplier's own invoice, as printed on it. */
    public function supplierDocument(): ?string
    {
        return $this->supplier_invoice;
    }

    /** `PUR-000012`, or null while it is a draft. */
    public function reference(): ?string
    {
        return $this->number === null ? null : DocumentType::Purchase->reference($this->number);
    }

    /** What the supplier invoiced: the sum of the lines, in the currency of the purchase. */
    public function invoiceTotal(): Money
    {
        $currency = Currency::from($this->currency);
        $total = Money::zero($currency);
        foreach ($this->lines as $line) {
            $total = $total->plus(Money::of($line->unit_cost, $currency)->times($line->quantity)->rounded(Scale::TOTAL));
        }

        return $total;
    }
}
