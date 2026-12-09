<?php

namespace App\Reports;

use App\Export\Table;

/**
 * Turns the data of each report into a {@see Table} for the Excel and PDF files (ATB-12.7). Titles
 * and column names follow the language the app is using; the rows are the ones the screen shows.
 */
final class ReportTables
{
    /**
     * @param  list<array<string, mixed>>  $rows  The rows of {@see ProductProfitability::between()}.
     */
    public static function productProfitability(array $rows, ?string $from, ?string $to, ?string $category): Table
    {
        return new Table(
            __('exports.titles.product_profitability'),
            [...self::dates($from, $to), self::filter('category', $category)],
            self::columns(['product' => 'text', 'code' => 'text', 'quantity' => 'number', 'sales' => 'number', 'cost' => 'number', 'profit' => 'number', 'margin' => 'number']),
            array_map(fn (array $row): array => [
                'product' => $row['product']['name'], 'code' => $row['product']['code'], 'quantity' => $row['sold_quantity'],
                'sales' => $row['sales'], 'cost' => $row['cost'], 'profit' => $row['profit'], 'margin' => $row['margin'],
            ], $rows),
        );
    }

    /**
     * @param  array{period: array{from: string, to: string}, granularity: string, rows: list<array<string, string|null>>, total: array<string, string|null>, previous: array<string, string|null>}  $report
     */
    public static function salesByPeriod(array $report): Table
    {
        $rows = array_map(fn (array $row): array => ['bucket' => $row['period']] + $row, $report['rows']);
        $rows[] = ['bucket' => __('exports.total')] + $report['total'];
        $rows[] = ['bucket' => __('exports.previous')] + $report['previous'];

        return new Table(
            __('exports.titles.sales_by_period'),
            [...self::dates($report['period']['from'], $report['period']['to']), ['label' => __('exports.filters.group_by'), 'value' => __('exports.granularity.'.$report['granularity'])]],
            self::columns(['bucket' => 'text', 'sales' => 'number', 'cost' => 'number', 'profit' => 'number', 'margin' => 'number']),
            $rows,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows  The rows of {@see ProjectsComparison::for()}.
     */
    public static function projectsComparison(array $rows, ?string $from, ?string $to): Table
    {
        return new Table(
            __('exports.titles.projects_comparison'),
            self::dates($from, $to),
            self::columns(['project' => 'text', 'sales' => 'number', 'cost' => 'number', 'profit' => 'number', 'margin' => 'number', 'inventory' => 'number', 'receivable' => 'number', 'payable' => 'number']),
            array_map(fn (array $row): array => [
                'project' => $row['project']['name'], 'sales' => $row['sales'], 'cost' => $row['cost'], 'profit' => $row['profit'], 'margin' => $row['margin'],
                'inventory' => $row['inventory_value'], 'receivable' => $row['receivable'], 'payable' => $row['payable'],
            ], $rows),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows  The rows of {@see PurchaseProfitability::between()}.
     */
    public static function purchaseProfitability(array $rows, ?string $from, ?string $to): Table
    {
        return new Table(
            __('exports.titles.purchase_profitability'),
            self::dates($from, $to),
            self::columns(['purchase' => 'text', 'supplier' => 'text', 'date' => 'text', 'invested' => 'number', 'sales' => 'number', 'cost_of_sales' => 'number', 'profit' => 'number', 'margin' => 'number', 'stock_value' => 'number', 'lost' => 'number']),
            array_map(fn (array $row): array => [
                'purchase' => $row['purchase']['reference'], 'supplier' => $row['purchase']['supplier'], 'date' => $row['purchase']['date'],
                'invested' => $row['invested'], 'sales' => $row['sales'], 'cost_of_sales' => $row['cost_of_sales'], 'profit' => $row['profit'],
                'margin' => $row['margin'], 'stock_value' => $row['stock_value'], 'lost' => $row['lost_cost'],
            ], $rows),
        );
    }

    /**
     * @param  array{rows: list<array<string, mixed>>, total: string}  $report  The answer of {@see InventoryValuation::for()}.
     */
    public static function inventoryValuation(array $report, ?string $warehouse, ?string $product): Table
    {
        $rows = array_map(fn (array $row): array => [
            'warehouse' => $row['warehouse']['name'], 'product' => $row['product']['name'], 'batch' => $row['batch']['number'],
            'location' => $row['in_transit'] ? __('exports.in_transit') : $row['location'],
            'quantity' => $row['quantity'], 'unit_cost' => $row['unit_cost'], 'value' => $row['value'],
        ], $report['rows']);
        $rows[] = ['warehouse' => __('exports.total'), 'value' => $report['total']];

        return new Table(
            __('exports.titles.inventory_valuation'),
            [self::filter('warehouse', $warehouse), self::filter('product', $product)],
            self::columns(['warehouse' => 'text', 'product' => 'text', 'batch' => 'text', 'location' => 'text', 'quantity' => 'number', 'unit_cost' => 'number', 'value' => 'number']),
            $rows,
        );
    }

    /**
     * @param  array<string, 'text'|'number'>  $columns  Column key to type; the label comes from the language files.
     * @return list<array{key: string, label: string, type: 'text'|'number'}>
     */
    private static function columns(array $columns): array
    {
        $list = [];
        foreach ($columns as $key => $type) {
            $list[] = ['key' => $key, 'label' => __('exports.columns.'.$key), 'type' => $type];
        }

        return $list;
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private static function dates(?string $from, ?string $to): array
    {
        return [self::filter('from', $from), self::filter('to', $to)];
    }

    /**
     * @return array{label: string, value: string}
     */
    private static function filter(string $name, ?string $value): array
    {
        return ['label' => __('exports.filters.'.$name), 'value' => $value ?? __('exports.filters.all')];
    }
}
