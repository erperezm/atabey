<?php

use App\Stats\Indicators;

return [

    /*
    |--------------------------------------------------------------------------
    | Dashboard indicators (ATB-14.2)
    |--------------------------------------------------------------------------
    |
    | The classes (implementing App\Stats\Indicator) shown in each category tab of the dashboard,
    | in the order they appear. The indicator stories of E14 add theirs here.
    |
    */

    'indicators' => [
        'sales' => [
            Indicators\ProductsBelowMargin::class,
            Indicators\ProductAbc::class,
            Indicators\CustomerAbc::class,
            Indicators\CustomersAtRisk::class,
            Indicators\CustomerTicket::class,
            Indicators\CustomerConcentration::class,
            Indicators\SellerProfit::class,
            Indicators\SellerDiscounts::class,
            Indicators\SellerOverdue::class,
            Indicators\CategoryMargin::class,
        ],
        'purchases' => [
            Indicators\PurchaseVsExpected::class,
            Indicators\ImportCostShare::class,
            Indicators\FreightPerUnit::class,
            Indicators\CostIncrease::class,
            Indicators\DollarEffect::class,
        ],
        'inventory' => [
            Indicators\InventoryDays::class,
            Indicators\TiedUpCapital::class,
            Indicators\ExpiryRisk::class,
            Indicators\DaysOfCover::class,
            Indicators\ShrinkageShare::class,
        ],
        'finance' => [
            Indicators\CollectionDays::class,
            Indicators\ReceivablesAging::class,
            Indicators\SupplierCalendar::class,
            Indicators\CashForecast::class,
            Indicators\NetProfit::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reorder suggestion (ATB-14.3)
    |--------------------------------------------------------------------------
    |
    | A product with fewer days of cover than `below_days` should be ordered; the suggestion
    | brings it to `target_days` of cover at the pace it sold in the period.
    |
    */

    'reorder' => [
        'below_days' => 15,
        'target_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Red alerts (ATB-14.8)
    |--------------------------------------------------------------------------
    |
    | When an indicator is a problem: `above` the threshold or `below` it. A card of the
    | dashboard shows the alert in red with what to do, and the weekly email lists them.
    | Indicators that are only information have no rule. Percentages are in percent, money in pesos.
    |
    */

    'alerts' => [
        'products_below_margin' => ['when' => 'above', 'threshold' => '0'],
        'inventory_days' => ['when' => 'above', 'threshold' => '90'],
        'tied_up_capital' => ['when' => 'above', 'threshold' => '0'],
        'expiry_risk' => ['when' => 'above', 'threshold' => '0'],
        'days_of_cover' => ['when' => 'above', 'threshold' => '0'],
        'customers_at_risk' => ['when' => 'above', 'threshold' => '0'],
        'customer_concentration' => ['when' => 'above', 'threshold' => '60'],
        'seller_discounts' => ['when' => 'above', 'threshold' => '10'],
        'seller_overdue' => ['when' => 'above', 'threshold' => '0'],
        'receivables_aging' => ['when' => 'above', 'threshold' => '20'],
        'cash_forecast' => ['when' => 'below', 'threshold' => '0'],
        'net_profit' => ['when' => 'below', 'threshold' => '0'],
        'purchase_vs_expected' => ['when' => 'below', 'threshold' => '-5'],
        'import_cost_share' => ['when' => 'above', 'threshold' => '30'],
        'shrinkage_share' => ['when' => 'above', 'threshold' => '2'],
        'cost_increase' => ['when' => 'above', 'threshold' => '0'],
        'dollar_effect' => ['when' => 'above', 'threshold' => '0'],
    ],

];
