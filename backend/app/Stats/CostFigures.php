<?php

namespace App\Stats;

use App\Projects\CurrentProject;
use App\Purchasing\PurchaseStatus;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The queries behind the cost indicators of the dashboard (ATB-14.9): what purchases cost to bring
 * in, what shrinkage cost, how purchase costs moved and what the dollar did to what was paid. All in
 * pesos and without voided documents.
 */
class CostFigures
{
    public function __construct(private readonly CurrentProject $current) {}

    /**
     * The confirmed purchases of the period with the value of their goods, the expenses added to
     * them (freight, customs, transport…), the units received and their weight.
     *
     * @return list<object{id: int, number: ?int, supplier_id: int, supplier: string, origin: ?string, kind: string, goods: string, expenses: string, units: string, kilos: string, unweighed: int}>
     */
    public function purchases(Period $period): array
    {
        $pid = $this->current->id();
        $rows = DB::table('purchases as p')->join('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->where('p.project_id', $pid)->where('p.status', PurchaseStatus::Confirmed->value)->whereNull('p.voided_at')
            ->whereBetween('p.purchase_date', [$period->from->toDateString(), $period->to->toDateString()])
            ->selectRaw('p.id, p.number, p.supplier_id, s.name as supplier, p.origin, p.kind, p.exchange_rate')->get();

        $lines = DB::table('purchase_lines as l')->join('purchases as p', 'p.id', '=', 'l.purchase_id')
            ->leftJoin('packagings as k', 'k.id', '=', 'l.packaging_id')->join('products as pr', 'pr.id', '=', 'l.product_id')
            ->whereIn('l.purchase_id', $rows->pluck('id'))
            ->groupBy('l.purchase_id')
            ->selectRaw('l.purchase_id, SUM(l.quantity * l.unit_cost) as goods, SUM(l.quantity * COALESCE(k.factor, 1)) as units,
                SUM(l.quantity * COALESCE(k.factor, 1) * COALESCE(pr.weight_per_unit, 0)) as kilos, SUM(pr.weight_per_unit IS NULL) as unweighed')
            ->get()->keyBy('purchase_id');
        $expenses = DB::table('purchase_expenses')->whereIn('purchase_id', $rows->pluck('id'))
            ->groupBy('purchase_id')->selectRaw('purchase_id, SUM(amount_dop) as total')->get()->keyBy('purchase_id');

        $purchases = [];
        foreach ($rows as $row) {
            $line = $lines->get($row->id);
            $purchases[] = (object) [
                'id' => (int) $row->id, 'number' => $row->number === null ? null : (int) $row->number, 'supplier_id' => (int) $row->supplier_id,
                'supplier' => (string) $row->supplier, 'origin' => $row->origin, 'kind' => (string) $row->kind,
                // The goods are in the currency of the document: at its rate they are pesos.
                'goods' => (string) BigDecimal::of((string) ($line->goods ?? '0'))->multipliedBy((string) $row->exchange_rate),
                'expenses' => (string) ($expenses->get($row->id)->total ?? '0'),
                'units' => (string) ($line->units ?? '0'), 'kilos' => (string) ($line->kilos ?? '0'), 'unweighed' => (int) ($line->unweighed ?? 0),
            ];
        }

        return $purchases;
    }

    /**
     * What shrinkage cost in the period by reason, warehouse and location.
     *
     * @return list<object{reason: string, warehouse: string, location: string, cost: string}>
     */
    public function shrinkage(Period $period): array
    {
        /** @var list<object{reason: string, warehouse: string, location: string, cost: string}> $rows */
        $rows = DB::table('shrinkages as h')->join('shrinkage_reasons as r', 'r.id', '=', 'h.shrinkage_reason_id')
            ->join('locations as l', 'l.id', '=', 'h.location_id')->join('warehouses as w', 'w.id', '=', 'l.warehouse_id')
            ->where('h.project_id', $this->current->id())->whereNull('h.voided_at')
            ->whereBetween(DB::raw('DATE(h.created_at)'), [$period->from->toDateString(), $period->to->toDateString()])
            ->groupBy('r.name', 'w.name', 'l.name')
            ->selectRaw('r.name as reason, w.name as warehouse, l.name as location, SUM(h.total_cost) as cost')->get()->all();

        return $rows;
    }

    /** What the sales of the period amounted to, without ITBIS and after discounts. */
    public function sales(Period $period): string
    {
        return (string) DB::table('sales')->where('project_id', $this->current->id())->whereNull('voided_at')
            ->whereBetween('sold_on', [$period->from->toDateString(), $period->to->toDateString()])->sum('subtotal');
    }

    /**
     * The cost of one unit of each product on a day: that of the latest batch received by then.
     *
     * @return array<int, array{name: string, cost: string}>
     */
    public function costsOn(Carbon $day): array
    {
        $pid = $this->current->id();
        $rows = DB::table('batches as b')->join('products as p', 'p.id', '=', 'b.product_id')
            ->where('b.project_id', $pid)
            ->whereRaw('b.id = (SELECT MAX(x.id) FROM batches x WHERE x.product_id = b.product_id AND x.project_id = ? AND DATE(x.created_at) <= ?)', [$pid, $day->toDateString()])
            ->selectRaw('b.product_id, p.name, b.unit_cost')->get();

        $costs = [];
        foreach ($rows as $row) {
            $costs[(int) $row->product_id] = ['name' => (string) $row->name, 'cost' => (string) $row->unit_cost];
        }

        return $costs;
    }

    /**
     * What the dollar did to the debts paid in dollars in the period, per supplier: dollars paid and
     * the difference in pesos against their value when invoiced (positive is a loss).
     *
     * @return list<object{supplier: string, paid: string, difference: string}>
     */
    public function dollarEffect(Period $period): array
    {
        /** @var list<object{supplier: string, paid: string, difference: string}> $rows */
        $rows = DB::table('supplier_payment_allocations as a')->join('supplier_payments as p', 'p.id', '=', 'a.supplier_payment_id')
            ->join('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->where('a.project_id', $this->current->id())->whereNull('p.voided_at')->where('p.currency', 'USD')
            ->whereBetween('p.paid_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->groupBy('s.id', 's.name')->selectRaw('s.name as supplier, SUM(a.paid) as paid, SUM(a.exchange_difference) as difference')->get()->all();

        return $rows;
    }
}
