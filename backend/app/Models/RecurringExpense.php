<?php

namespace App\Models;

use App\Audit\Audited;
use App\Expenses\PaymentTerms;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An expense that repeats every month, such as rent (ATB-5.9). Once a month the scheduler creates a
 * draft from it, which the operator then reviews and confirms like any other expense.
 *
 * @property int $id
 * @property int $project_id
 * @property int $expense_category_id
 * @property string $description
 * @property int|null $supplier_id
 * @property string|null $type_606
 * @property PaymentTerms $payment_terms
 * @property string $currency
 * @property numeric-string $amount In its own currency
 * @property int $day_of_month 1 to 28
 * @property bool $active
 * @property string|null $last_generated_month YYYY-MM
 * @property int|null $created_by
 * @property-read ExpenseCategory $category
 * @property-read Supplier|null $supplier
 */
class RecurringExpense extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = [
        'expense_category_id', 'description', 'supplier_id', 'type_606', 'payment_terms', 'currency', 'amount', 'day_of_month', 'active',
    ];

    protected function auditLogName(): string
    {
        return 'recurring_expenses';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['payment_terms' => PaymentTerms::class, 'day_of_month' => 'integer', 'active' => 'boolean'];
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
}
