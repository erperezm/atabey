<?php

namespace App\Reports;

use App\Projects\CurrentProject;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * What each product sold and earned in a period (ATB-12.3): quantity in base units, sales without
 * ITBIS and after discounts, cost, profit and real margin, all in pesos. Voided sales count for
 * nothing. The query is scoped to the current project through the `project_id` of the sales.
 */
final class ProductProfitability
{
    public function __construct(private readonly CurrentProject $current) {}

    /**
     * @return list<array{product: array{id: int, code: string, name: string}, sold_quantity: string, sales: string, cost: string, profit: string, margin: string|null}>
     */
    public function between(?string $from, ?string $to, ?int $categoryId = null): array
    {
        $rows = DB::table('sale_lines as l')
            ->join('sales as s', 's.id', '=', 'l.sale_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('s.project_id', $this->current->id())->whereNull('s.voided_at')
            ->when($from !== null, fn ($q) => $q->where('s.sold_on', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('s.sold_on', '<=', $to))
            ->when($categoryId !== null, fn ($q) => $q->where('p.category_id', $categoryId))
            ->groupBy('p.id', 'p.code', 'p.name')
            ->selectRaw('p.id, p.code, p.name, SUM(l.base_quantity) as quantity, SUM(l.net_amount) as sales, SUM(l.cost) as cost')
            ->get();

        $report = [];
        foreach ($rows as $row) {
            $sales = BigDecimal::of((string) $row->sales)->toScale(2, RoundingMode::HalfUp);
            $cost = BigDecimal::of((string) $row->cost)->toScale(2, RoundingMode::HalfUp);
            $profit = $sales->minus($cost);
            $report[] = [
                'product' => ['id' => (int) $row->id, 'code' => (string) $row->code, 'name' => (string) $row->name],
                'sold_quantity' => (string) BigDecimal::of((string) $row->quantity)->toScale(3, RoundingMode::HalfUp),
                'sales' => (string) $sales,
                'cost' => (string) $cost,
                'profit' => (string) $profit,
                // Percent of the sales; empty when nothing was earned from a sale of zero.
                'margin' => $sales->isZero() ? null : (string) $profit->multipliedBy(100)->dividedBy($sales, 2, RoundingMode::HalfUp),
            ];
        }

        // The most profitable products first.
        usort($report, fn (array $a, array $b): int => BigDecimal::of($b['profit'])->compareTo($a['profit']) ?: strcmp($a['product']['name'], $b['product']['name']));

        return $report;
    }
}
