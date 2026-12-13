<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The part of a supplier payment that went to one debt (ATB-10.2).
 *
 * @property int $id
 * @property int $project_id
 * @property int $supplier_payment_id
 * @property int $payable_id
 * @property numeric-string $applied In the currency of the debt
 * @property numeric-string $paid In the currency of the payment
 * @property numeric-string $exchange_difference In pesos; positive is a loss
 * @property-read Payable $payable
 * @property-read SupplierPayment $payment
 */
class SupplierPaymentAllocation extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['supplier_payment_id', 'payable_id', 'applied', 'paid', 'exchange_difference'];

    /** @return BelongsTo<Payable, $this> */
    public function payable(): BelongsTo
    {
        return $this->belongsTo(Payable::class);
    }

    /** @return BelongsTo<SupplierPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class, 'supplier_payment_id');
    }
}
