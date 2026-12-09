<?php

namespace App\Accounting;

use App\Models\CustomerPayment;
use App\Models\CustomerReturn;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Payments\PaymentMethod;
use Brick\Math\BigDecimal;

/**
 * The entries of sales and of what customers pay (ATB-16.3, the example of the proposal).
 *
 * A sale debits what the customer gave (cash or bank when paid at the till, receivable on credit)
 * and credits taxable and exempt sales and the ITBIS charged; the cost of the goods leaves
 * inventory into cost of goods sold. A collection moves money from receivable to cash or bank.
 */
final class SalePoster
{
    public const SALE = 'sale';

    public const COLLECTION = 'customer_payment';

    public const RETURN = 'customer_return';

    public function __construct(private readonly Journal $journal) {}

    /** Posts a new or corrected sale, replacing what it had posted before. */
    public function post(Sale $sale, ?int $userId): void
    {
        // Fresh: a corrected sale still holds the lines it had before in memory.
        $sale->load('lines');
        $taxable = BigDecimal::zero();
        $exempt = BigDecimal::zero();
        foreach ($sale->lines as $line) {
            $this->isTaxable($line) ? $taxable = $taxable->plus($line->net_amount) : $exempt = $exempt->plus($line->net_amount);
        }

        // What the business takes for itself is no sale: its cost goes to internal consumption.
        $sale->loadMissing('customer');
        $cost = $sale->customer?->is_internal === true ? AccountRole::InternalUse : AccountRole::CostOfGoodsSold;

        $till = CustomerPayment::query()->where('sale_id', $sale->id)->first();
        $this->journal->post(self::SALE, $sale->id, $sale->sold_on, __('accounting.sale', ['number' => $sale->number]), [
            PostingLine::debit($till === null ? AccountRole::Receivable : $this->moneyRole($till->method), $sale->total),
            PostingLine::credit(AccountRole::SalesTaxable, $taxable),
            PostingLine::credit(AccountRole::SalesExempt, $exempt),
            PostingLine::credit(AccountRole::ItbisCharged, $sale->itbis_total),
            PostingLine::debit($cost, $sale->cost_total),
            PostingLine::credit(AccountRole::Inventory, $sale->cost_total),
        ], $userId);
    }

    /** Posts what a customer paid against invoices on credit. */
    public function postCollection(CustomerPayment $payment, ?int $userId): void
    {
        $this->journal->post(self::COLLECTION, $payment->id, $payment->paid_on, __('accounting.collection', ['number' => $payment->number]), [
            PostingLine::debit($this->moneyRole($payment->method), $payment->amount),
            PostingLine::credit(AccountRole::Receivable, $payment->amount),
        ], $userId);
    }

    /**
     * Posts the goods a customer brought back: the sale is taken back into sales returns and the
     * ITBIS charged, the customer's balance goes down or the money is handed back, and the cost of
     * the goods leaves cost of goods sold into inventory again.
     */
    public function postReturn(CustomerReturn $return, ?int $userId): void
    {
        $return->loadMissing('customer');
        $cost = $return->customer?->is_internal === true ? AccountRole::InternalUse : AccountRole::CostOfGoodsSold;
        $money = $return->refund_method === null ? AccountRole::Cash : $this->moneyRole($return->refund_method);

        $this->journal->post(self::RETURN, $return->id, $return->returned_on, __('accounting.customer_return', ['number' => $return->number]), [
            PostingLine::debit(AccountRole::SalesReturns, $return->subtotal),
            PostingLine::debit(AccountRole::ItbisCharged, $return->itbis_total),
            PostingLine::credit(AccountRole::Receivable, $return->balance_applied),
            PostingLine::credit($money, $return->refunded),
            PostingLine::debit(AccountRole::Inventory, $return->cost_total),
            PostingLine::credit($cost, $return->cost_total),
        ], $userId);
    }

    /** Takes back the entry of a voided sale. */
    public function void(Sale $sale, ?int $userId): void
    {
        $this->journal->reverse(self::SALE, $sale->id, $userId);
    }

    /** Takes back the entry of a voided collection. */
    public function voidCollection(CustomerPayment $payment, ?int $userId): void
    {
        $this->journal->reverse(self::COLLECTION, $payment->id, $userId);
    }

    /** Where the money of a payment sits: the till for cash, the bank for everything else. */
    public function moneyRole(PaymentMethod $method): AccountRole
    {
        return $method === PaymentMethod::Cash ? AccountRole::Cash : AccountRole::Bank;
    }

    private function isTaxable(SaleLine $line): bool
    {
        return BigDecimal::of($line->itbis_amount)->isPositive();
    }
}
