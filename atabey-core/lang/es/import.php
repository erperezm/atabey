<?php

return [
    'supplier_without_tax_id' => 'El proveedor ":name" necesita RNC o cédula; los proveedores sin uno aún no se pueden importar.',
    'unknown_supplier' => 'El proveedor ":name" no está en la hoja Proveedores ni en el proyecto.',
    'purchase_without_lines' => 'La compra no tiene líneas en la hoja Líneas de compra.',
    'unknown_product' => 'El producto ":code" no está en la hoja Productos ni en el proyecto.',
    'unknown_location' => 'El almacén ":warehouse" con la localización ":location" no existe en el proyecto.',
    'unknown_expense_category' => 'El tipo de gasto ":name" no existe en el proyecto.',
    'unreadable_file' => 'El archivo no es una hoja .xlsx legible.',
    'unknown_batch' => 'El lote ":batch" del producto ":code" no existe; importe primero la compra que lo trajo.',
    'unknown_transfer_place' => 'El almacén y la localización del traslado no existen en el proyecto.',
];
