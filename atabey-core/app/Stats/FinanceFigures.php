<?php

namespace App\Stats;

use App\Models\Customer;
use App\Models\DailyRate;
use App\Models\Supplier;
use App\Payables\PayableStatus;
use App\Projects\CurrentProject;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The queries behind the statement indicators of the dashboard (ATB-14.6): how fast customers
 * pay, what is owed to the business and what the business owes. Balances are the ones today
 * (what has been paid so far), looked at as of a day: only documents issued by that day count.
 */
class FinanceFigures
{
    public function __construct(private readonly CurrentProject $current) {}

    /**
     * The credit sales of the period that are paid in full: customer, days granted and days taken to
     * collect the last payment.
     *
     * @return list<array{customer_id: int, granted: int, took: int}>
     */
    public function collected(Period $period): array
    {
        $rows = DB::table('sales as s')
            ->join('customer_payment_allocations as a', 'a.sale_id', '=', 's.id')
            ->join('customer_payments as p', 'p.id', '=', 'a.customer_payment_id')
            ->where('s.project_id', $this->current->id())->whereNull('s.voided_at')->whereNull('p.voided_at')
            ->where('s.payment_type', 'credit')->whereNotNull('s.customer_id')->whereNotNull('s.due_date')
            ->whereBetween('s.sold_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->whereColumn('s.amount_paid', '>=', 's.total')
            ->groupBy('s.id', 's.customer_id', 's.sold_on', 's.due_date')
            ->selectRaw('s.customer_id, s.sold_on, s.due_date, MAX(p.paid_on) as paid_on')->get();

        $collected = [];
        foreach ($rows as $row) {
            $sold = Carbon::parse((string) $row->sold_on)->startOfDay();
            $collected[] = [
                'customer_id' => (int) $row->customer_id,
                'granted' => (int) $sold->diffInDays(Carbon::parse((string) $row->due_date)->startOfDay()),
                'took' => max(0, (int) $sold->diffInDays(Carbon::parse((string) $row->paid_on)->startOfDay())),
            ];
        }

        return $collected;
    }

    /**
     * What customers still owe on credit sales made by the day: customer, due date and balance.
     *
     * @return list<array{customer_id: int, due: Carbon, balance: BigDecimal}>
     */
    public function receivables(Carbon $asOf): array
    {
        $rows = DB::table('sales')->where('project_id', $this->current->id())->whereNull('voided_at')
            ->where('payment_type', 'credit')->whereNotNull('customer_id')->whereNotNull('due_date')
            ->where('sold_on', '<=', $asOf->toDateString())->whereColumn('amount_paid', '<', 'total')
            ->selectRaw('customer_id, due_date, total - amount_paid as balance')->get();

        return $rows->map(fn (object $row): array => [
            'customer_id' => (int) $row->customer_id, 'due' => Carbon::parse((string) $row->due_date)->startOfDay(), 'balance' => BigDecimal::of((string) $row->balance),
        ])->all();
    }

    /**
     * What the business still owes suppliers on documents issued by the day, in pesos: supplier, due
     * date and balance. Dollars are converted at the latest rate set by the day; without one they are left out.
     *
     * @return list<array{supplier_id: int, due: Carbon, balance: BigDecimal}>
     */
    public function payables(Carbon $asOf): array
    {
        $rate = $this->dollarRate($asOf);
        $rows = DB::table('payables')->where('project_id', $this->current->id())->where('status', PayableStatus::Open->value)
            ->where('issued_on', '<=', $asOf->toDateString())->whereColumn('amount_paid', '<', 'amount')
            ->selectRaw('supplier_id, due_date, currency, amount - amount_paid as balance')->get();

        $payables = [];
        foreach ($rows as $row) {
            $balance = BigDecimal::of((string) $row->balance);
            if ($row->currency === 'USD') {
                if ($rate === null) {
                    continue;
                }
                $balance = $balance->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);
            }
            $payables[] = ['supplier_id' => (int) $row->supplier_id, 'due' => Carbon::parse((string) $row->due_date)->startOfDay(), 'balance' => $balance];
        }

        return $payables;
    }

    /** The pesos per dollar of the latest day up to the given one, or null when none was ever set. */
    public function dollarRate(Carbon $asOf): ?BigDecimal
    {
        $row = DailyRate::query()->whereDate('rate_date', '<=', $asOf->toDateString())->orderByDesc('rate_date')->first();

        return $row === null ? null : BigDecimal::of((string) $row->dop_per_usd);
    }

    /**
     * @return array<int, string>
     */
    public function customerNames(): array
    {
        return Customer::query()->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    public function supplierNames(): array
    {
        return Supplier::query()->pluck('name', 'id')->all();
    }
}
