<?php

namespace App\Pricing;

use App\Models\Batch;
use App\Models\Product;
use App\Models\Project;
use App\Purchasing\PriceSuggester;
use App\Stock\StockBalance;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Everything the screen needs to price a product (ATB-6.1 to 6.3): its costs, the price the
 * project's rules suggest, and what a price (the one saved or one being tried) earns. Both prices
 * are given as the project publishes them, with or without ITBIS.
 */
final class ProductPricing
{
    public function __construct(
        private readonly PriceSuggester $suggester,
        private readonly ItbisBreakdown $itbis,
        private readonly ProfitCalculator $profit,
    ) {}

    /**
     * @param  string|null  $tryPrice  A price to look at instead of the saved one
     * @return array<string, mixed>
     */
    public function for(Product $product, Project $project, ?string $tryPrice = null): array
    {
        $latest = Batch::query()->where('product_id', $product->id)->orderByDesc('id')->value('unit_cost');
        $average = $this->averageCost($product);
        $includes = $project->prices_include_itbis;
        $rate = (string) $project->itbis_rate;

        $percent = $product->profit_percent ?? $project->profit_percent;
        $suggested = null;
        if ($latest !== null) {
            $net = $this->suggester->suggest((string) $latest, (string) $percent, $project->profit_method)['price'];
            // The suggestion is a price without ITBIS: publish it as the project does.
            $published = $includes && $product->itbis_applies
                ? $this->itbis->of($net, false, $rate, true)['final']
                : $net;
            $suggested = ['published' => $published] + $this->itbis->of($published, $includes, $rate, $product->itbis_applies);
        }

        $price = $tryPrice ?? $product->sale_price;
        $current = null;
        if ($price !== null) {
            $breakdown = $this->itbis->of($price, $includes, $rate, $product->itbis_applies);
            $current = ['published' => (string) BigDecimal::of($price)->toScale(4, RoundingMode::HalfUp)] + $breakdown
                + ['profit' => $latest === null ? null : $this->profit->of($breakdown['net'], (string) $latest)];
        }

        return [
            'product' => ['id' => $product->id, 'code' => $product->code, 'name' => $product->name, 'itbis_applies' => $product->itbis_applies],
            'settings' => [
                'profit_method' => $project->profit_method->value,
                'profit_percent' => (string) $percent,
                'percent_from' => $product->profit_percent === null ? 'project' : 'product',
                'itbis_rate' => $rate,
                'prices_include_itbis' => $includes,
            ],
            'cost' => ['latest' => $latest === null ? null : (string) $latest, 'average' => $average],
            'suggested' => $suggested,
            'price' => $current,
        ];
    }

    /** What the stock on hand cost per unit on average, weighted by how much each batch holds. */
    private function averageCost(Product $product): ?string
    {
        $rows = StockBalance::query()
            ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
            ->where('batches.product_id', $product->id)
            ->where('stock_balances.quantity', '>', 0)
            ->selectRaw('batches.unit_cost as cost, SUM(stock_balances.quantity) as quantity')
            ->groupBy('batches.id', 'batches.unit_cost')
            ->get();

        $quantity = BigDecimal::zero();
        $value = BigDecimal::zero();
        foreach ($rows as $row) {
            $quantity = $quantity->plus((string) $row->getAttribute('quantity'));
            $value = $value->plus(BigDecimal::of((string) $row->getAttribute('cost'))->multipliedBy((string) $row->getAttribute('quantity')));
        }

        return $quantity->isPositive() ? (string) $value->dividedBy($quantity, 4, RoundingMode::HalfUp) : null;
    }
}
