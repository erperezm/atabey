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

];
