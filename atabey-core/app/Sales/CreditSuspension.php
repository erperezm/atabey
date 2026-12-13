<?php

namespace App\Sales;

use App\Models\Customer;
use App\Models\Sale;
use Illuminate\Support\Carbon;

/**
 * Suspends the credit of a customer who has an invoice overdue by more than their own limit of
 * days (30 unless changed on the customer; empty means never suspend). A suspended customer
 * can still buy and pay in cash, and credit is back as soon as the old invoices are paid.
 */
final class CreditSuspension
{
    /**
     * @param  int|null  $exceptSaleId  A sale being corrected does not count against itself
     */
    public function isSuspended(Customer $customer, ?int $exceptSaleId = null): bool
    {
        if ($customer->suspend_after_days === null) {
            return false;
        }

        // Overdue by MORE than the allowed days: due before today minus those days.
        $cutoff = Carbon::today()->subDays($customer->suspend_after_days);

        return Sale::query()
            ->where('customer_id', $customer->id)->where('payment_type', 'credit')
            ->whereNull('voided_at')->whereColumn('amount_paid', '<', 'total')
            ->whereNotNull('due_date')->whereDate('due_date', '<', $cutoff->toDateString())
            ->when($exceptSaleId !== null, fn ($query) => $query->where('id', '!=', $exceptSaleId))
            ->exists();
    }
}
