<?php

namespace App\Accounting;

use App\Models\SupplierPayment;
use App\Money\Currency;
use App\Money\Scale;
use App\Payments\PaymentMethod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The entry of what the business pays its suppliers (ATB-16.3). The debt leaves payables at the
 * pesos it was booked for; the money leaves cash or the bank; the difference between what the
 * dollars cost on the day of the payment and on the day of the invoice goes to exchange loss or
 * gain, as the payment already shows on each allocation.
 */
final class SupplierPoster
{
    public const PAYMENT = 'supplier_payment';

    public function __construct(private readonly Journal $journal) {}

    public function post(SupplierPayment $payment, ?int $userId): void
    {
        $payment->load('allocations.payable.source');
        $lines = [];
        $money = BigDecimal::zero();
        $differences = BigDecimal::zero();
        foreach ($payment->allocations as $allocation) {
            $payable = $allocation->payable;
            // What the debt was booked for in pesos, at the rate of its invoice.
            $booked = BigDecimal::of($allocation->applied)->multipliedBy($payable->source->exchange_rate)->toScale(Scale::TOTAL, RoundingMode::HalfUp);
            $lines[] = PostingLine::debit($payable->currency === Currency::DOP->value ? AccountRole::PayableLocal : AccountRole::PayableForeign, $booked);
            $money = $money->plus($booked)->plus($allocation->exchange_difference);
            $differences = $differences->plus($allocation->exchange_difference);
        }
        $lines[] = $differences->isNegative() ? PostingLine::credit(AccountRole::FxGain, $differences->abs()) : PostingLine::debit(AccountRole::FxLoss, $differences);
        $lines[] = PostingLine::credit($this->moneyRole($payment), $money);

        $this->journal->post(self::PAYMENT, $payment->id, $payment->paid_on, __('accounting.supplier_payment', ['number' => $payment->number]), $lines, $userId);
    }

    public function void(SupplierPayment $payment, ?int $userId): void
    {
        $this->journal->reverse(self::PAYMENT, $payment->id, $userId);
    }

    /** Cash leaves the till; anything else leaves the bank, in dollars when it was a dollar payment. */
    private function moneyRole(SupplierPayment $payment): AccountRole
    {
        return match (true) {
            $payment->method === PaymentMethod::Cash => AccountRole::Cash,
            $payment->currency === Currency::USD->value => AccountRole::BankUsd,
            default => AccountRole::Bank,
        };
    }
}
