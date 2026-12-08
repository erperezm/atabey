<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A cost that comes with a purchase, such as freight or customs (ATB-5.3). It has its own
 * currency and rate, so a dollar purchase can carry a peso freight.
 *
 * @property int $id
 * @property int $project_id
 * @property int $purchase_id
 * @property int $position
 * @property int $expense_category_id
 * @property string $description
 * @property int|null $supplier_id
 * @property string $currency
 * @property numeric-string $exchange_rate
 * @property numeric-string $amount In its own currency
 * @property numeric-string $amount_dop The same in pesos
 * @property-read ExpenseCategory $category
 * @property-read Supplier|null $supplier
 */
class PurchaseExpense extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = [
        'position', 'expense_category_id', 'description', 'supplier_id', 'currency', 'exchange_rate',
        'amount', 'amount_dop',
    ];

    protected function auditLogName(): string
    {
        return 'purchase_expenses';
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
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
