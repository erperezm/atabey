<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a customer return: how much of a sale line came back and what that is worth (ATB-8.4).
 *
 * @property int $id
 * @property int $project_id
 * @property int $customer_return_id
 * @property int $sale_line_id
 * @property numeric-string $quantity In the unit the line was sold in
 * @property numeric-string $base_quantity In base units
 * @property numeric-string $net_amount Without ITBIS
 * @property numeric-string $itbis_amount
 * @property numeric-string $total
 * @property numeric-string $cost
 * @property-read SaleLine $saleLine
 */
class CustomerReturnLine extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['sale_line_id', 'quantity', 'base_quantity', 'net_amount', 'itbis_amount', 'total', 'cost'];

    protected function auditLogName(): string
    {
        return 'customer_return_lines';
    }

    /** @return BelongsTo<SaleLine, $this> */
    public function saleLine(): BelongsTo
    {
        return $this->belongsTo(SaleLine::class);
    }
}
