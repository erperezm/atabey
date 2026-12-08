<?php

namespace App\Sales;

use App\Models\Customer;
use App\Models\Sale;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;

/**
 * Warnings when invoicing on credit to a customer who is over their limit or has overdue
 * invoices (ATB-11.1). They are shown to the seller and never stop the sale.
 */
final class CreditWarnings
{
    public const OVER_LIMIT = 'over_credit_limit';

    public const OVERDUE = 'has_overdue_invoices';

    /**
     * @return list<string> Codes of the warnings that apply
     */
    public function for(Sale $sale): array
    {
        if ($sale->payment_type !== 'credit' || $sale->customer_id === null) {
            return [];
        }

        $customer = Customer::query()->findOrFail($sale->customer_id);
        $open = Sale::query()->where('customer_id', $customer->id)->where('payment_type', 'credit')
            ->whereNull('voided_at')->whereColumn('amount_paid', '<', 'total')->get();

        $warnings = [];
        $owed = $open->reduce(fn (BigDecimal $sum, Sale $s): BigDecimal => $sum->plus($s->total)->minus($s->amount_paid), BigDecimal::zero());
        if ($customer->credit_limit !== null && $owed->isGreaterThan($customer->credit_limit)) {
            $warnings[] = self::OVER_LIMIT;
        }

        $today = Carbon::today();
        if ($open->contains(fn (Sale $s): bool => $s->id !== $sale->id && $s->due_date !== null && $s->due_date->lt($today))) {
            $warnings[] = self::OVERDUE;
        }

        return $warnings;
    }
}
