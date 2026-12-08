<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The part of a collection that went to one credit invoice (ATB-11.2).
 *
 * @property int $id
 * @property int $project_id
 * @property int $customer_payment_id
 * @property int $sale_id
 * @property numeric-string $applied
 * @property-read Sale $sale
 * @property-read CustomerPayment $payment
 */
class CustomerPaymentAllocation extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['customer_payment_id', 'sale_id', 'applied'];

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<CustomerPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(CustomerPayment::class, 'customer_payment_id');
    }
}
