<?php

namespace App\Receivables;

use App\Accounting\SalePoster;
use App\Models\CustomerPayment;
use App\Models\Project;
use App\Models\Sale;
use App\Numbering\DocumentNumbering;
use App\Numbering\DocumentType;
use App\Payments\PaymentMethod;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Collects money from a customer and applies it to one or more of its credit invoices (ATB-11.2).
 *
 * Sales are in pesos, so there is no conversion. Nothing above the balance of an invoice is
 * accepted, the balances are read under a row lock so two collections cannot spend the same
 * balance, and either everything is recorded or nothing is. Voiding a collection makes the
 * invoices owe the money again.
 */
final class CustomerCollector
{
    public function __construct(private readonly DocumentNumbering $numbering, private readonly SalePoster $books) {}

    /**
     * @param  array{customer_id: int, paid_on: string, method: string, reference?: string|null, note?: string|null, allocations: list<array{sale_id: int, amount: string}>}  $data
     */
    public function collect(Project $project, array $data, ?int $userId): CustomerPayment
    {
        return DB::transaction(function () use ($project, $data, $userId): CustomerPayment {
            $ids = array_map(fn (array $a): int => (int) $a['sale_id'], $data['allocations']);
            // Locked in a fixed order so two collections over the same invoices cannot deadlock.
            $sales = Sale::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $total = BigDecimal::zero();
            $rows = [];
            foreach ($data['allocations'] as $i => $allocation) {
                $sale = $sales->get((int) $allocation['sale_id']);
                $applied = $this->applied($sale, (string) $allocation['amount'], (int) $data['customer_id'], "allocations.{$i}.amount");
                $total = $total->plus($applied);
                $rows[] = ['sale' => $sale, 'applied' => $applied];
            }

            $payment = new CustomerPayment([
                'number' => $this->numbering->next($project, DocumentType::Payment),
                'customer_id' => $data['customer_id'],
                'paid_on' => $data['paid_on'],
                'method' => PaymentMethod::from($data['method']),
                'reference' => $data['reference'] ?? null,
                'amount' => (string) $total->toScale(2),
                'note' => $data['note'] ?? null,
            ]);
            $payment->created_by = $userId;
            $payment->save();

            foreach ($rows as $row) {
                $payment->allocations()->create(['sale_id' => $row['sale']->id, 'applied' => (string) $row['applied']->toScale(2)]);
                $this->apply($row['sale'], $row['applied']);
            }
            $this->books->postCollection($payment, $userId);

            return $payment;
        });
    }

    /** Voids a collection: what it paid is owed again. The cash taken at the till belongs to its sale. */
    public function void(CustomerPayment $payment, ?int $userId, string $reason): void
    {
        DB::transaction(function () use ($payment, $userId, $reason): void {
            $locked = CustomerPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->sale_id !== null, 409, __('receivables.till_payment'));
            abort_if($locked->isVoided(), 409, __('receivables.payment_already_voided'));

            foreach ($locked->allocations()->orderBy('sale_id')->get() as $allocation) {
                $sale = Sale::query()->whereKey($allocation->sale_id)->lockForUpdate()->firstOrFail();
                $this->apply($sale, BigDecimal::of($allocation->applied)->negated());
            }

            $this->books->voidCollection($locked, $userId);
            $locked->markVoided($userId, $reason);
        });
    }

    private function applied(?Sale $sale, string $amount, int $customerId, string $field): BigDecimal
    {
        if ($sale === null || $sale->payment_type !== 'credit' || $sale->customer_id !== $customerId) {
            throw ValidationException::withMessages([$field => [__('receivables.not_this_customers')]]);
        }
        if ($sale->isVoided() || ! $sale->balance()->isPositive()) {
            throw ValidationException::withMessages([$field => [__('receivables.already_settled')]]);
        }

        $applied = BigDecimal::of($amount)->toScale(2);
        if (! $applied->isPositive()) {
            throw ValidationException::withMessages([$field => [__('receivables.amount_positive')]]);
        }
        if ($applied->isGreaterThan($sale->balance())) {
            throw ValidationException::withMessages([$field => [__('receivables.above_balance', ['balance' => (string) $sale->balance()])]]);
        }

        return $applied;
    }

    /** Adds to what was paid of an invoice (negative to take it back). */
    private function apply(Sale $sale, BigDecimal $applied): void
    {
        $sale->forceFill(['amount_paid' => (string) BigDecimal::of($sale->amount_paid)->plus($applied)->toScale(2)])->save();
    }
}
