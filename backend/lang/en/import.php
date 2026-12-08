<?php

return [
    'supplier_without_tax_id' => 'The supplier ":name" needs an RNC or a cédula; suppliers without one cannot be imported yet.',
    'unknown_supplier' => 'The supplier ":name" is not in the Proveedores sheet or in the project.',
    'purchase_without_lines' => 'The purchase has no lines in the Líneas de compra sheet.',
    'unknown_product' => 'The product ":code" is not in the Productos sheet or in the project.',
    'unknown_location' => 'The warehouse ":warehouse" with the location ":location" does not exist in the project.',
    'unknown_expense_category' => 'The expense type ":name" does not exist in the project.',
    'unreadable_file' => 'The file is not a readable .xlsx spreadsheet.',
    'unknown_batch' => 'The batch ":batch" of the product ":code" does not exist; import the purchase that brought it first.',
    'unknown_transfer_place' => 'The warehouse and location of the transfer do not exist in the project.',
];
