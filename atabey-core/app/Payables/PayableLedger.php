<?php

namespace App\Payables;

use App\Expenses\PaymentTerms;
use App\Models\Expense;
use App\Models\Payable;
use App\Models\Purchase;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps the payable of a purchase or expense in step with the document (ATB-10.1).
 *
 * A confirmed credit document owes its supplier the invoice total until it is due; a cash one
 * owes nothing. Voiding the document cancels the payable, and so does turning a credit document
 * into a cash one by correcting it, but neither is possible once a payment was applied: the
 * payment has to be undone first.
 */
final class PayableLedger
{
    /**
     * Creates or updates the payable after the document was confirmed or corrected. The caller
     * runs it inside the transaction that saves the document.
     */
    public function sync(Purchase|Expense $source): ?Payable
    {
        $existing = $this->find($source);

        if ($source->payment_terms !== PaymentTerms::Credit || $source->due_date === null || $source->supplier_id === null) {
            if ($existing !== null) {
                $this->assertNoPayments($existing);
                $existing->delete();
            }

            return null;
        }

        [$issuedOn, $amount] = $source instanceof Purchase
            ? [$source->purchase_date, $source->invoiceTotal()->amount(2)]
            : [$source->expense_date, $source->amount];

        $paid = $existing->amount_paid ?? '0.00';
        // Payments were made in the currency of the debt: it cannot change under them.
        abort_if($existing !== null && BigDecimal::of($paid)->isPositive() && $existing->currency !== $source->currency, 409, __('payables.has_payments'));
        abort_if(BigDecimal::of($paid)->isGreaterThan($amount), 409, __('payables.below_paid'));

        $payable = $existing ?? new Payable;
        $payable->source_type = $source->getMorphClass();
        $payable->source_id = $source->id;
        $payable->fill([
            'supplier_id' => $source->supplier_id,
            'issued_on' => $issuedOn,
            'due_date' => $source->due_date,
            'currency' => $source->currency,
            'amount' => $amount,
            'amount_paid' => $paid,
            'status' => BigDecimal::of($paid)->isEqualTo($amount) ? PayableStatus::Paid : PayableStatus::Open,
        ])->save();

        return $payable;
    }

    /** Cancels the payable of a voided document. Refused (409) when it already has payments. */
    public function void(Purchase|Expense $source): void
    {
        $payable = $this->find($source);

        if ($payable === null) {
            return;
        }

        $this->assertNoPayments($payable);
        $payable->forceFill(['status' => PayableStatus::Voided])->save();
    }

    /** Removes the payable of a document that is deleted (only possible once it was voided). */
    public function forget(Purchase|Expense $source): void
    {
        $this->find($source)?->delete();
    }

    private function find(Model $source): ?Payable
    {
        return Payable::query()->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())->lockForUpdate()->first();
    }

    private function assertNoPayments(Payable $payable): void
    {
        abort_if(BigDecimal::of($payable->amount_paid)->isPositive(), 409, __('payables.has_payments'));
    }
}
