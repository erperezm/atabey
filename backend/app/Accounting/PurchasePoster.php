<?php

namespace App\Accounting;

use App\Expenses\PaymentTerms;
use App\Models\Expense;
use App\Models\Purchase;
use App\Money\Scale;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The entries of what the business buys and spends (ATB-16.3).
 *
 * A purchase puts the goods and the expenses of the container into inventory (they are part of the
 * cost, as the proration already treats them). The goods are owed to the supplier on credit, or
 * paid from the till; the expenses were paid when they happened. A general expense goes to the
 * account of its category and is owed or paid the same way. Everything is posted in pesos at the
 * rate of the document, so a dollar debt later paid at another rate leaves a difference in
 * exchange gain or loss.
 */
final class PurchasePoster
{
    public const PURCHASE = 'purchase';

    public const EXPENSE = 'expense';

    public function __construct(private readonly Journal $journal) {}

    /** Posts a confirmed or corrected purchase, replacing what it had posted before. */
    public function post(Purchase $purchase, ?int $userId): void
    {
        // Fresh: a corrected purchase still holds the lines and expenses it had before in memory.
        $purchase->load('lines', 'expenses');
        $rate = BigDecimal::of($purchase->exchange_rate);
        $goods = BigDecimal::zero();
        foreach ($purchase->lines as $line) {
            $goods = $goods->plus(BigDecimal::of($line->unit_cost)->multipliedBy($line->quantity)->multipliedBy($rate)->toScale(Scale::TOTAL, RoundingMode::HalfUp));
        }
        $expenses = BigDecimal::zero();
        foreach ($purchase->expenses as $expense) {
            $expenses = $expenses->plus($expense->amount_dop);
        }

        $this->journal->post(self::PURCHASE, $purchase->id, $purchase->purchase_date, __('accounting.purchase', ['number' => $purchase->number]), [
            PostingLine::debit(AccountRole::Inventory, $goods->plus($expenses)),
            PostingLine::credit($this->owedOrPaid($purchase->payment_terms, $purchase->currency), $goods),
            PostingLine::credit(AccountRole::Cash, $expenses),
        ], $userId);
    }

    /** Takes back the entry of a voided purchase. */
    public function void(Purchase $purchase, ?int $userId): void
    {
        $this->journal->reverse(self::PURCHASE, $purchase->id, $userId);
    }

    /** Posts a confirmed general expense to the account of its category. */
    public function postExpense(Expense $expense, ?int $userId): void
    {
        $expense->load('category.account');
        $account = $expense->category->account;

        $this->journal->post(self::EXPENSE, $expense->id, $expense->expense_date, __('accounting.expense', ['number' => $expense->number]), [
            $account === null ? PostingLine::debit(AccountRole::GeneralExpense, $expense->amount_dop) : PostingLine::debitAccount($account, $expense->amount_dop),
            PostingLine::credit($this->owedOrPaid($expense->payment_terms, $expense->currency), $expense->amount_dop),
        ], $userId);
    }

    /** Takes back the entry of a voided expense. */
    public function voidExpense(Expense $expense, ?int $userId): void
    {
        $this->journal->reverse(self::EXPENSE, $expense->id, $userId);
    }

    /** What is credited: the till when paid at once, else the debt to a local or foreign supplier. */
    private function owedOrPaid(PaymentTerms $terms, string $currency): AccountRole
    {
        if ($terms === PaymentTerms::Cash) {
            return AccountRole::Cash;
        }

        return $currency === 'DOP' ? AccountRole::PayableLocal : AccountRole::PayableForeign;
    }
}
