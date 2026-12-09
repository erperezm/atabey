<?php

return [
    'filters' => [
        'from' => 'From',
        'to' => 'To',
        'range' => 'Range',
        'group_by' => 'Group by',
        'category' => 'Category',
        'purchase' => 'Purchase',
        'warehouse' => 'Warehouse',
        'product' => 'Product',
        'all' => 'All',
        'none' => 'Not set',
    ],
    'granularity' => ['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'year' => 'Year'],
    'columns' => [
        'product' => 'Product', 'code' => 'Code', 'quantity' => 'Quantity sold', 'sales' => 'Sales', 'cost' => 'Cost',
        'profit' => 'Profit', 'margin' => 'Margin %', 'bucket' => 'Starting', 'project' => 'Project', 'inventory' => 'Stock value',
        'receivable' => 'Owed to us', 'payable' => 'We owe', 'purchase' => 'Purchase', 'supplier' => 'Supplier', 'date' => 'Date',
        'invested' => 'Invested', 'cost_of_sales' => 'Cost of sales', 'stock_value' => 'In stock', 'lost' => 'Lost',
        'warehouse' => 'Warehouse', 'batch' => 'Batch', 'location' => 'Location', 'unit_cost' => 'Unit cost', 'value' => 'Value',
    ],
    'titles' => [
        'product_profitability' => 'Profitability per product',
        'sales_by_period' => 'Sales and profit per period',
        'projects_comparison' => 'Compare projects',
        'purchase_profitability' => 'Profitability per purchase',
        'inventory_valuation' => 'Inventory valuation',
    ],
    'total' => 'Total',
    'previous' => 'Period before',
    'in_transit' => 'In transit',
];
