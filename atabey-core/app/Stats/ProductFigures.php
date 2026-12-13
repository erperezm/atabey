<?php

namespace App\Stats;

use App\Models\Product;
use App\Models\Project;
use App\Projects\CurrentProject;
use App\Projects\ProfitMethod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The aggregate queries behind the product indicators of the dashboard (ATB-14.3): what was sold
 * in a period, what the stock held on a day, and when each product last sold. They run in SQL
 * on the current project and leave voided sales out.
 */
class ProductFigures
{
    public function __construct(private readonly CurrentProject $current) {}

    /**
     * What each product sold in the period: quantity in base units, net amount (no ITBIS) and cost.
     *
     * @return array<int, array{quantity: string, net: string, cost: string}>
     */
    public function sold(Period $period): array
    {
        $rows = DB::table('sale_lines as l')->join('sales as s', 's.id', '=', 'l.sale_id')
            ->where('s.project_id', $this->current->id())->whereNull('s.voided_at')
            ->whereBetween('s.sold_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->groupBy('l.product_id')
            ->selectRaw('l.product_id, SUM(l.base_quantity) as quantity, SUM(l.net_amount) as net, SUM(l.cost) as cost')
            ->get();

        $sold = [];
        foreach ($rows as $row) {
            $sold[(int) $row->product_id] = ['quantity' => (string) $row->quantity, 'net' => (string) $row->net, 'cost' => (string) $row->cost];
        }

        return $sold;
    }

    /**
     * The day each product last sold, up to and including a day.
     *
     * @return array<int, Carbon>
     */
    public function lastSale(Carbon $upTo): array
    {
        $rows = DB::table('sale_lines as l')->join('sales as s', 's.id', '=', 'l.sale_id')
            ->where('s.project_id', $this->current->id())->whereNull('s.voided_at')
            ->where('s.sold_on', '<=', $upTo->toDateString())
            ->groupBy('l.product_id')->selectRaw('l.product_id, MAX(s.sold_on) as last_sale')->get();

        $last = [];
        foreach ($rows as $row) {
            $last[(int) $row->product_id] = Carbon::parse((string) $row->last_sale)->startOfDay();
        }

        return $last;
    }

    /**
     * The batches that held stock at the end of a day, rebuilt from the ledger so past days can be
     * asked too. Goods in transit between warehouses are not counted: they are in no location.
     *
     * @return Collection<int, object{batch_id: int, product_id: int, batch_number: ?string, unit_cost: string, expiry_date: ?string, batch_created: string, quantity: string}>
     */
    public function stockAt(Carbon $day): Collection
    {
        /** @var Collection<int, object{batch_id: int, product_id: int, batch_number: ?string, unit_cost: string, expiry_date: ?string, batch_created: string, quantity: string}> $rows */
        $rows = DB::table('stock_movements as m')->join('batches as b', 'b.id', '=', 'm.batch_id')
            ->where('m.project_id', $this->current->id())->where('m.created_at', '<=', $day->copy()->endOfDay())
            ->groupBy('b.id', 'b.product_id', 'b.batch_number', 'b.unit_cost', 'b.expiry_date', 'b.created_at')
            ->havingRaw('SUM(m.quantity) > 0')
            ->selectRaw('b.id as batch_id, b.product_id, b.batch_number, b.unit_cost, b.expiry_date, b.created_at as batch_created, SUM(m.quantity) as quantity')
            ->get();

        return $rows;
    }

    /**
     * The products of the project (deleted ones too, as they may still have history).
     *
     * @return array<int, Product>
     */
    public function products(): array
    {
        return Product::withTrashed()->get()->keyBy('id')->all();
    }

    /** The margin (percent of the price that is profit) the project aims for on a product. */
    public function targetMargin(Product $product): BigDecimal
    {
        $project = $this->project();
        $percent = BigDecimal::of((string) ($product->profit_percent ?? $project->profit_percent));
        if ($project->profit_method === ProfitMethod::Margin) {
            return $percent;
        }

        // A markup of 25% on cost is a margin of 20% on the price.
        return $percent->multipliedBy(100)->dividedBy($percent->plus(100), 2, RoundingMode::HalfUp);
    }

    public function project(): Project
    {
        $project = $this->current->get();
        abort_if($project === null, 404);

        return $project;
    }
}
