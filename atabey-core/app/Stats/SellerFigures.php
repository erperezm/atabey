<?php

namespace App\Stats;

use App\Models\User;
use App\Projects\CurrentProject;
use Illuminate\Support\Facades\DB;

/**
 * The aggregate queries behind the seller indicators of the dashboard (ATB-14.5). Voided sales
 * are left out.
 */
class SellerFigures
{
    public function __construct(private readonly CurrentProject $current) {}

    /**
     * What each seller sold in the period: number of sales, subtotal after discounts, discounts given and profit.
     *
     * @return array<int, array{sales: int, subtotal: string, discount: string, profit: string}>
     */
    public function sold(Period $period): array
    {
        $rows = DB::table('sales')->where('project_id', $this->current->id())->whereNull('voided_at')
            ->whereBetween('sold_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->groupBy('seller_id')
            ->selectRaw('seller_id, COUNT(*) as sales, SUM(subtotal) as subtotal, SUM(discount_total) as discount, SUM(profit_total) as profit')->get();

        $sold = [];
        foreach ($rows as $row) {
            $sold[(int) $row->seller_id] = [
                'sales' => (int) $row->sales, 'subtotal' => (string) $row->subtotal, 'discount' => (string) $row->discount, 'profit' => (string) $row->profit,
            ];
        }

        return $sold;
    }

    /**
     * What each seller's credit sales still owed at the end of the day and was due before it.
     * The paid amount is the one today: a payment made after the day is not undone.
     *
     * @return array<int, array{invoices: int, amount: string, oldest_due: string}>
     */
    public function overdue(Period $period): array
    {
        $rows = DB::table('sales')->where('project_id', $this->current->id())->whereNull('voided_at')
            ->whereNotNull('due_date')->where('due_date', '<', $period->to->toDateString())
            ->where('sold_on', '<=', $period->to->toDateString())->whereColumn('amount_paid', '<', 'total')
            ->groupBy('seller_id')
            ->selectRaw('seller_id, COUNT(*) as invoices, SUM(total - amount_paid) as amount, MIN(due_date) as oldest_due')->get();

        $overdue = [];
        foreach ($rows as $row) {
            $overdue[(int) $row->seller_id] = ['invoices' => (int) $row->invoices, 'amount' => (string) $row->amount, 'oldest_due' => (string) $row->oldest_due];
        }

        return $overdue;
    }

    /**
     * The names of the people who may have sold in the project.
     *
     * @return array<int, string>
     */
    public function names(): array
    {
        return User::query()->pluck('name', 'id')->all();
    }
}
