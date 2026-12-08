<?php

namespace App\Sales;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\Project;
use App\Models\Sale;
use App\Numbering\DocumentNumbering;
use App\Numbering\DocumentType;
use App\Payments\PaymentMethod;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;

/**
 * What a sale has been paid (ATB-13.6, ATB-11.1).
 *
 * A cash sale is paid at the till: processing it records a payment for the whole total. A credit
 * sale owes its total until its due date, the customer's credit days after the sale; what
 * customers pay later is recorded as collections (ATB-11.2). Used inside the transaction that
 * processes, corrects or voids the sale.
 */
final class SalePayments
{
    public function __construct(private readonly DocumentNumbering $numbering) {}

    /** Brings the payment of a new or corrected sale in line with its total and way of paying. */
    public function sync(Project $project, Sale $sale, ?PaymentMethod $method, ?int $userId): void
    {
        $till = $this->till($sale);

        if ($sale->payment_type === 'credit') {
            // Credit: nothing is taken at the till; the customer's days decide when it is due.
            $till?->delete();
            $paid = $till === null ? BigDecimal::of($sale->amount_paid) : BigDecimal::zero();
            abort_if($paid->isGreaterThan($sale->total), 409, __('receivables.below_paid'));
            $customer = Customer::query()->findOrFail($sale->customer_id);
            $sale->forceFill([
                'due_date' => Carbon::parse($sale->sold_on)->addDays($customer->credit_days)->toDateString(),
                'amount_paid' => (string) $paid->toScale(2),
            ])->save();

            return;
        }

        // Cash: collected in full right now. A sale that already had collections cannot become cash.
        abort_if($till === null && BigDecimal::of($sale->amount_paid)->isPositive(), 409, __('receivables.has_payments'));
        $total = BigDecimal::of($sale->total);

        if ($total->isZero()) {
            $till?->delete();
        } else {
            $payment = $till ?? new CustomerPayment;
            $payment->fill([
                'customer_id' => $sale->customer_id,
                'sale_id' => $sale->id,
                'paid_on' => $sale->sold_on->toDateString(),
                'method' => $method ?? $till->method ?? PaymentMethod::Cash,
                'amount' => $sale->total,
            ]);
            if (! $payment->exists) {
                $payment->number = $this->numbering->next($project, DocumentType::Payment);
                $payment->created_by = $userId;
            }
            $payment->save();
        }

        $sale->forceFill(['due_date' => null, 'amount_paid' => $sale->total])->save();
    }

    /**
     * Takes the payment of a voided sale back: what was taken at the till is voided with it. A
     * credit sale that was already paid in part cannot be voided until those payments are.
     */
    public function void(Sale $sale, ?int $userId, string $reason): void
    {
        $till = $this->till($sale);

        if ($till === null) {
            abort_if(BigDecimal::of($sale->amount_paid)->isPositive(), 409, __('receivables.has_payments'));

            return;
        }

        $till->markVoided($userId, $reason);
        $sale->forceFill(['amount_paid' => '0.00'])->save();
    }

    /** Removes the payment taken at the till of a sale that is deleted. */
    public function forget(Sale $sale): void
    {
        CustomerPaymentAllocation::query()->where('sale_id', $sale->id)->get()->each(fn (CustomerPaymentAllocation $a) => $a->delete());
        CustomerPayment::query()->where('sale_id', $sale->id)->get()->each(fn (CustomerPayment $p) => $p->delete());
    }

    private function till(Sale $sale): ?CustomerPayment
    {
        return CustomerPayment::query()->where('sale_id', $sale->id)->first();
    }
}
