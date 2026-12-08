<?php

namespace App\Models;

use App\Audit\Audited;
use App\Payables\PayableStatus;
use App\Projects\BelongsToProject;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * What the business owes a supplier for one purchase or expense bought on credit (ATB-10.1).
 * The debt stays in the currency of the invoice.
 *
 * @property int $id
 * @property int $project_id
 * @property string $source_type `purchase` or `expense` (morph map)
 * @property int $source_id
 * @property int $supplier_id
 * @property Carbon $issued_on
 * @property Carbon $due_date
 * @property string $currency
 * @property numeric-string $amount
 * @property numeric-string $amount_paid
 * @property PayableStatus $status
 * @property-read Supplier $supplier
 * @property-read Purchase|Expense $source
 */
class Payable extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['supplier_id', 'issued_on', 'due_date', 'currency', 'amount', 'amount_paid', 'status'];

    protected function auditLogName(): string
    {
        return 'payables';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['issued_on' => 'date', 'due_date' => 'date', 'status' => PayableStatus::class];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** What is still owed, in the currency of the invoice. */
    public function balance(): string
    {
        return (string) BigDecimal::of($this->amount)->minus($this->amount_paid)->toScale(2);
    }

    /** Owing and past its due date on the given day. */
    public function isOverdue(Carbon $today): bool
    {
        return $this->status === PayableStatus::Open && $this->due_date->lt($today->copy()->startOfDay());
    }
}
