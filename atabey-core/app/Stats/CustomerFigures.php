<?php

namespace App\Stats;

use App\Models\Customer;
use App\Projects\CurrentProject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The aggregate queries behind the customer indicators of the dashboard (ATB-14.4). Sales
 * without a customer (counter sales) and voided sales are left out.
 */
class CustomerFigures
{
    public function __construct(private readonly CurrentProject $current) {}

    /**
     * What each customer bought in the period: number of sales, total with ITBIS and profit.
     *
     * @return array<int, array{purchases: int, total: string, profit: string}>
     */
    public function bought(Period $period): array
    {
        $rows = DB::table('sales')->where('project_id', $this->current->id())->whereNull('voided_at')->whereNotNull('customer_id')
            ->whereBetween('sold_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->groupBy('customer_id')->selectRaw('customer_id, COUNT(*) as purchases, SUM(total) as total, SUM(profit_total) as profit')->get();

        $bought = [];
        foreach ($rows as $row) {
            $bought[(int) $row->customer_id] = ['purchases' => (int) $row->purchases, 'total' => (string) $row->total, 'profit' => (string) $row->profit];
        }

        return $bought;
    }

    /**
     * How often each customer has bought up to a day: the days they bought on (several sales on
     * one day count once), the first and the last of them.
     *
     * @return array<int, array{days: int, first: Carbon, last: Carbon}>
     */
    public function history(Carbon $upTo): array
    {
        $rows = DB::table('sales')->where('project_id', $this->current->id())->whereNull('voided_at')->whereNotNull('customer_id')
            ->where('sold_on', '<=', $upTo->toDateString())
            ->groupBy('customer_id')->selectRaw('customer_id, COUNT(DISTINCT sold_on) as days, MIN(sold_on) as first, MAX(sold_on) as last')->get();

        $history = [];
        foreach ($rows as $row) {
            $history[(int) $row->customer_id] = [
                'days' => (int) $row->days, 'first' => Carbon::parse((string) $row->first)->startOfDay(), 'last' => Carbon::parse((string) $row->last)->startOfDay(),
            ];
        }

        return $history;
    }

    /**
     * The names of the customers of the project.
     *
     * @return array<int, string>
     */
    public function names(): array
    {
        return Customer::query()->pluck('name', 'id')->all();
    }
}
