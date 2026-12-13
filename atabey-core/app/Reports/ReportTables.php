<?php

namespace App\Reports;

use App\Accounting\Books;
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

    /**
     * The journal as one row per line of each entry.
     *
     * @param  list<array<string, mixed>>  $entries  The entries of {@see Books::journal()}.
     */
    public static function journal(array $entries, ?string $from, ?string $to): Table
    {
        $rows = [];
        foreach ($entries as $entry) {
            foreach ($entry['lines'] as $line) {
                $rows[] = [
                    'date' => $entry['entry_date'], 'description' => $entry['description'], 'account' => self::account($line['account']),
                    'debit' => $line['debit'], 'credit' => $line['credit'],
                ];
            }
        }

        return new Table(
            __('exports.titles.journal'),
            self::dates($from, $to),
            self::columns(['date' => 'text', 'description' => 'text', 'account' => 'text', 'debit' => 'number', 'credit' => 'number']),
            $rows,
        );
    }

    /**
     * The ledger of an account, opening balance first and closing balance last.
     *
     * @param  array{account: array<string, mixed>, opening: string, rows: list<array<string, mixed>>, debit: string, credit: string, closing: string}  $ledger
     */
    public static function ledger(array $ledger, ?string $from, ?string $to): Table
    {
        $rows = [['description' => __('exports.opening'), 'balance' => $ledger['opening']]];
        foreach ($ledger['rows'] as $row) {
            $rows[] = ['date' => $row['entry_date'], 'description' => $row['description'], 'debit' => $row['debit'], 'credit' => $row['credit'], 'balance' => $row['balance']];
        }
        $rows[] = ['description' => __('exports.total'), 'debit' => $ledger['debit'], 'credit' => $ledger['credit'], 'balance' => $ledger['closing']];

        return new Table(
            __('exports.titles.ledger'),
            [['label' => __('exports.filters.account'), 'value' => self::account($ledger['account'])], ...self::dates($from, $to)],
            self::columns(['date' => 'text', 'description' => 'text', 'debit' => 'number', 'credit' => 'number', 'balance' => 'number']),
            $rows,
        );
    }

    /**
     * @param  array{rows: list<array<string, mixed>>, totals: array<string, string>}  $balance  The answer of {@see Books::trialBalance()}.
     */
    public static function trialBalance(array $balance, ?string $from, ?string $to): Table
    {
        $rows = array_map(fn (array $row): array => [
            'account' => self::account($row['account']), 'opening' => $row['opening'], 'debit' => $row['debit'], 'credit' => $row['credit'],
            'debit_balance' => $row['debit_balance'], 'credit_balance' => $row['credit_balance'],
        ], $balance['rows']);
        $rows[] = ['account' => __('exports.total')] + $balance['totals'];

        return new Table(
            __('exports.titles.trial_balance'),
            self::dates($from, $to),
            self::columns(['account' => 'text', 'opening' => 'number', 'debit' => 'number', 'credit' => 'number', 'debit_balance' => 'number', 'credit_balance' => 'number']),
            $rows,
        );
    }

    /**
     * @param  array{sections: array<string, list<array<string, mixed>>>, totals: array<string, string>}  $statement  The answer of {@see Statements::incomeStatement()}.
     */
    public static function incomeStatement(array $statement, ?string $from, ?string $to): Table
    {
        $t = $statement['totals'];
        $rows = [
            ...self::section('income', $statement['sections']['income'], $t['income']),
            ...self::section('cost', $statement['sections']['cost'], $t['cost']),
            ['line' => __('exports.statement.gross_profit'), 'amount' => $t['gross_profit']],
            ...self::section('expense', $statement['sections']['expense'], $t['expense']),
            ['line' => __('exports.statement.net_profit'), 'amount' => $t['net_profit']],
        ];

        return new Table(__('exports.titles.income_statement'), self::dates($from, $to), self::columns(['line' => 'text', 'amount' => 'number']), $rows);
    }

    /**
     * @param  array{as_of: string|null, sections: array<string, list<array<string, mixed>>>, totals: array<string, string>}  $sheet  The answer of {@see Statements::balanceSheet()}.
     */
    public static function balanceSheet(array $sheet): Table
    {
        $t = $sheet['totals'];
        $rows = [
            ...self::section('asset', $sheet['sections']['asset'], $t['assets']),
            ...self::section('liability', $sheet['sections']['liability'], $t['liabilities']),
            ...self::section('equity', $sheet['sections']['equity'], $t['equity'], [['line' => __('exports.statement.result'), 'amount' => $t['result']]]),
            ['line' => __('exports.statement.liabilities_equity'), 'amount' => $t['liabilities_equity']],
        ];

        return new Table(__('exports.titles.balance_sheet'), $sheet['as_of'] === null ? [] : [['label' => __('exports.filters.as_of'), 'value' => $sheet['as_of']]], self::columns(['line' => 'text', 'amount' => 'number']), $rows);
    }

    /**
     * The lines of one section of a statement followed by its total.
     *
     * @param  list<array<string, mixed>>  $accounts
     * @param  list<array<string, string>>  $extra  Lines that are not accounts, shown before the total.
     * @return list<array<string, string>>
     */
    private static function section(string $name, array $accounts, string $total, array $extra = []): array
    {
        $rows = [['line' => __('exports.statement.'.$name), 'amount' => '']];
        foreach ($accounts as $row) {
            $rows[] = ['line' => '  '.self::account($row['account']), 'amount' => $row['amount']];
        }

        return [...$rows, ...$extra, ['line' => __('exports.statement.total_'.$name), 'amount' => $total]];
    }

    /**
     * An account as people read it: its code and its name in the language of the app.
     *
     * @param  array<string, mixed>  $account
     */
    private static function account(array $account): string
    {
        $name = app()->getLocale() === 'en' && is_string($account['name_en'] ?? null) ? $account['name_en'] : $account['name'];

        return $account['code'].' · '.$name;
    }
}
