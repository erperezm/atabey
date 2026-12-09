<?php

namespace App\Stats;

use App\Projects\CurrentProject;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The queries behind the profitability indicators of the dashboard (ATB-14.7), all in pesos and
 * without voided documents: the profit of sales, the general expenses and what shrinkage cost.
 */
class ProfitFigures
{
    public function __construct(private readonly CurrentProject $current) {}

    /** Profit of the sales of the period: their amount without ITBIS, after discounts, minus their cost. */
    public function salesProfit(Period $period): BigDecimal
    {
        return $this->sum(DB::table('sales')->where('project_id', $this->current->id())->whereNull('voided_at')
            ->whereBetween('sold_on', [$period->from->toDateString(), $period->to->toDateString()]), 'profit_total');
    }

    /** General expenses (confirmed, not from a purchase) of the period, in pesos. */
    public function expenses(Period $period): BigDecimal
    {
        return $this->sum(DB::table('expenses')->where('project_id', $this->current->id())->where('status', 'confirmed')->whereNull('voided_at')
            ->whereBetween('expense_date', [$period->from->toDateString(), $period->to->toDateString()]), 'amount_dop');
    }

    /** What the goods lost to shrinkage in the period cost. */
    public function shrinkage(Period $period): BigDecimal
    {
        return $this->sum(DB::table('shrinkages')->where('project_id', $this->current->id())->whereNull('voided_at')
            ->whereBetween(DB::raw('DATE(created_at)'), [$period->from->toDateString(), $period->to->toDateString()]), 'total_cost');
    }

    /**
     * What each category sold in the period: amount without ITBIS and cost.
     *
     * @return array<int, array{name: string, net: string, cost: string}>
     */
    public function byCategory(Period $period): array
    {
        $rows = DB::table('sale_lines as l')->join('sales as s', 's.id', '=', 'l.sale_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')->join('categories as c', 'c.id', '=', 'p.category_id')
            ->where('s.project_id', $this->current->id())->whereNull('s.voided_at')
            ->whereBetween('s.sold_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->groupBy('c.id', 'c.name')->selectRaw('c.id, c.name, SUM(l.net_amount) as net, SUM(l.cost) as cost')->get();

        $byCategory = [];
        foreach ($rows as $row) {
            $byCategory[(int) $row->id] = ['name' => (string) $row->name, 'net' => (string) $row->net, 'cost' => (string) $row->cost];
        }

        return $byCategory;
    }

    private function sum(Builder $query, string $column): BigDecimal
    {
        return BigDecimal::of((string) ($query->sum($column) ?? '0'));
    }
}
