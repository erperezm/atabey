<?php

namespace App\Payables;

use App\Accounting\SupplierPoster;
use App\Models\Payable;
use App\Models\Project;
use App\Models\SupplierPayment;
use App\Money\Currency;
use App\Money\DailyRates;
use App\Money\Money;
use App\Money\Scale;
use App\Numbering\DocumentNumbering;
use App\Numbering\DocumentType;
use App\Payments\PaymentMethod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pays a supplier and applies the money to one or more of its debts (ATB-10.2).
 *
 * The caller says which debts and how much of each, in the currency of the debt. The server
 * works out what that costs in the currency of the payment:
 *
 * - Pesos pay a debt in pesos or in dollars; dollars only pay debts in dollars.
 * - A dollar debt paid in pesos takes the rate of the payment day. What the dollars cost then,
 *   against what they cost when the invoice was booked, is the exchange difference, shown
 *   apart in pesos on every allocation (positive is a loss).
 * - Nothing above the outstanding balance of a debt is accepted, and the balances are read
 *   under a row lock so two payments cannot spend the same balance.
 */
final class SupplierPayer
{
    public function __construct(
        private readonly DailyRates $rates,
        private readonly DocumentNumbering $numbering,
        private readonly SupplierPoster $books,
    ) {}

    /**
     * @param  array{supplier_id: int, paid_on: string, method: string, reference?: string|null, currency: string, note?: string|null, allocations: list<array{payable_id: int, amount: string}>}  $data
     */
    public function pay(Project $project, array $data, ?int $userId): SupplierPayment
    {
        $currency = Currency::from($data['currency']);

        return DB::transaction(function () use ($project, $data, $userId, $currency): SupplierPayment {
            $ids = array_map(fn (array $a): int => (int) $a['payable_id'], $data['allocations']);
            // Locked in a fixed order so two payments over the same debts cannot deadlock.
            $payables = Payable::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($payables as $payable) {
                $payable->load('source');
            }

            $rate = $this->rateFor($currency, $payables->all(), $data['paid_on']);

            $paidTotal = Money::zero($currency);
            $rows = [];
            foreach ($data['allocations'] as $i => $allocation) {
                /** @var Payable|null $payable */
                $payable = $payables->get((int) $allocation['payable_id']);
                $row = $this->allocate($payable, $allocation['amount'], $currency, $rate, (int) $data['supplier_id'], "allocations.{$i}.amount");
                $paidTotal = $paidTotal->plus($row['paid']);
                $rows[] = $row;
            }

            $payment = new SupplierPayment([
                'number' => $this->numbering->next($project, DocumentType::SupplierPayment),
                'supplier_id' => $data['supplier_id'],
                'paid_on' => $data['paid_on'],
                'method' => PaymentMethod::from($data['method']),
                'reference' => $data['reference'] ?? null,
                'currency' => $currency->value,
                'exchange_rate' => $rate ?? '1.000000',
                'amount' => $paidTotal->amount(Scale::TOTAL),
                'amount_dop' => $currency === Currency::DOP
                    ? $paidTotal->amount(Scale::TOTAL)
                    : $paidTotal->times($rate ?? '1')->rounded(Scale::TOTAL)->amount(Scale::TOTAL),
                'note' => $data['note'] ?? null,
            ]);
            $payment->created_by = $userId;
            $payment->save();

            foreach ($rows as $row) {
                $payment->allocations()->create([
                    'payable_id' => $row['payable']->id,
                    'applied' => $row['applied']->amount(Scale::TOTAL),
                    'paid' => $row['paid']->amount(Scale::TOTAL),
                    'exchange_difference' => $row['difference']->amount(Scale::TOTAL),
                ]);
                $this->apply($row['payable'], $row['applied']->amount(Scale::TOTAL));
            }

            $this->books->post($payment, $userId);

            return $payment;
        });
    }

    /** Voids a payment: what it paid is owed again. */
    public function void(SupplierPayment $payment, ?int $userId, string $reason): void
    {
        DB::transaction(function () use ($payment, $userId, $reason): void {
            $locked = SupplierPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->isVoided(), 409, __('payables.payment_already_voided'));

            foreach ($locked->allocations()->orderBy('payable_id')->get() as $allocation) {
                $payable = Payable::query()->whereKey($allocation->payable_id)->lockForUpdate()->firstOrFail();
                $this->apply($payable, (string) BigDecimal::of($allocation->applied)->negated());
            }

            $this->books->void($locked, $userId);
            $locked->markVoided($userId, $reason);
        });
    }

    /**
     * The rate the payment uses, or null when no dollars are involved. Needed when the payment is
     * in dollars or any of its debts is; without the rate of that day nothing can be paid.
     *
     * @param  array<int, Payable>  $payables
     */
    private function rateFor(Currency $currency, array $payables, string $paidOn): ?string
    {
        $dollars = $currency === Currency::USD || collect($payables)->contains(fn (Payable $p): bool => $p->currency === Currency::USD->value);
        if (! $dollars) {
            return null;
        }

        $rate = $this->rates->on($paidOn) ?? throw ValidationException::withMessages([
            'paid_on' => [__('payables.rate_missing', ['date' => $paidOn])],
        ]);

        return $rate->value();
    }

    /**
     * @return array{payable: Payable, applied: Money, paid: Money, difference: Money}
     */
    private function allocate(?Payable $payable, string $amount, Currency $currency, ?string $rate, int $supplierId, string $field): array
    {
        if ($payable === null || $payable->supplier_id !== $supplierId) {
            throw ValidationException::withMessages([$field => [__('payables.not_this_suppliers')]]);
        }
        if ($payable->status !== PayableStatus::Open) {
            throw ValidationException::withMessages([$field => [__('payables.already_settled')]]);
        }

        $debtCurrency = Currency::from($payable->currency);
        if ($currency === Currency::USD && $debtCurrency === Currency::DOP) {
            throw ValidationException::withMessages([$field => [__('payables.dollars_for_pesos_debt')]]);
        }

        $applied = Money::of($amount, $debtCurrency)->rounded(Scale::TOTAL);
        if (! BigDecimal::of($amount)->isPositive() || $applied->isZero()) {
            throw ValidationException::withMessages([$field => [__('payables.amount_positive')]]);
        }
        if ($applied->toBigDecimal()->isGreaterThan($payable->balance())) {
            throw ValidationException::withMessages([$field => [__('payables.above_balance', ['balance' => (string) $payable->balance()])]]);
        }

        // A dollar debt paid in pesos costs the dollars at the rate of the day.
        $crosses = $debtCurrency !== $currency;
        $paid = $crosses ? $applied->times($rate ?? '1')->rounded(Scale::TOTAL) : $applied;
        $paid = Money::of($paid->amount(Scale::TOTAL), $currency);

        return ['payable' => $payable, 'applied' => $applied, 'paid' => $paid, 'difference' => $this->difference($payable, $applied, $rate)];
    }

    /**
     * What the dollars paid cost in pesos now against when the invoice was booked. Zero for a
     * debt in pesos.
     */
    private function difference(Payable $payable, Money $applied, ?string $rate): Money
    {
        $zero = Money::zero(Currency::DOP);
        $source = $payable->source;
        if ($payable->currency !== Currency::USD->value || $rate === null) {
            return $zero;
        }

        $diff = BigDecimal::of($applied->amount(Scale::TOTAL))->multipliedBy(BigDecimal::of($rate)->minus($source->exchange_rate));

        return Money::of($diff->toScale(Scale::TOTAL, RoundingMode::HalfUp), Currency::DOP);
    }

    /** Adds to what was paid of a debt (negative to take it back) and settles or reopens it. */
    private function apply(Payable $payable, string $applied): void
    {
        $paid = BigDecimal::of($payable->amount_paid)->plus($applied)->toScale(Scale::TOTAL);
        $payable->forceFill([
            'amount_paid' => (string) $paid,
            'status' => $paid->isEqualTo($payable->amount) ? PayableStatus::Paid : PayableStatus::Open,
        ])->save();
    }
}
