<?php

namespace App\Models;

use App\Audit\Audited;
use App\Expenses\ExpenseStatus;
use App\Expenses\PaymentTerms;
use App\Models\Concerns\CanBeVoided;
use App\Numbering\DocumentType;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A general expense of the business that does not come from a purchase (ATB-5.8).
 *
 * @property int $id
 * @property int $project_id
 * @property ExpenseStatus $status
 * @property int|null $number Handed out when it is confirmed
 * @property Carbon $expense_date
 * @property int $expense_category_id
 * @property string $description
 * @property int|null $supplier_id
 * @property string|null $receipt_number
 * @property string|null $type_606
 * @property PaymentTerms $payment_terms
 * @property Carbon|null $due_date
 * @property string $currency
 * @property numeric-string $exchange_rate
 * @property numeric-string $amount In its own currency
 * @property numeric-string $amount_dop In pesos
 * @property int|null $created_by
 * @property Carbon|null $confirmed_at
 * @property-read ExpenseCategory $category
 * @property-read Supplier|null $supplier
 * @property-read User|null $creator
 */
class Expense extends Model
{
    use Audited, BelongsToProject, CanBeVoided;

    /** @var list<string> */
    protected $fillable = [
        'expense_date', 'expense_category_id', 'description', 'supplier_id', 'receipt_number',
        'type_606', 'payment_terms', 'due_date', 'currency', 'exchange_rate', 'amount', 'amount_dop',
    ];

    protected function auditLogName(): string
    {
        return 'expenses';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ExpenseStatus::class,
            'payment_terms' => PaymentTerms::class,
            'expense_date' => 'date',
            'due_date' => 'date',
            'confirmed_at' => 'datetime',
            'voided_at' => 'datetime',
            'number' => 'integer',
        ];
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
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

    /** The number of the supplier's own receipt (NCF), as printed on it. */
    public function supplierDocument(): ?string
    {
        return $this->receipt_number;
    }

    /** `EXP-000012`, or null while it is a draft. */
    public function reference(): ?string
    {
        return $this->number === null ? null : DocumentType::Expense->reference($this->number);
    }
}
