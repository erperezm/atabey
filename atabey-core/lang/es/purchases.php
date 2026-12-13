<?php

return [
    'already_confirmed' => 'Esta compra ya está confirmada.',
    'not_draft' => 'Solo una compra en borrador se puede cambiar o eliminar.',
    'not_yours' => 'Solo quien creó este borrador, o un administrador, puede cambiarlo.',
    'product_inactive' => 'Este producto está desactivado y no se puede comprar.',
    'packaging_of_other_product' => 'Ese empaque pertenece a otro producto.',
    'expiry_required' => 'Este producto controla vencimiento, así que la línea necesita fecha de vencimiento antes de confirmar la compra.',
    'location_inactive' => 'Esa localización, o su almacén, está desactivada.',
    'line_not_of_purchase' => 'Esa línea no pertenece a esta compra.',
    'expense_not_of_purchase' => 'Ese gasto no pertenece a esta compra.',
    'product_without_weight' => 'Ese producto no tiene peso, así que no sirve para repartir gastos por peso.',
    'nothing_to_prorate_by_value' => 'Ninguna línea tiene costo, así que los gastos no se pueden repartir por valor.',
    'percent_must_be_100' => 'Los porcentajes de las líneas deben sumar 100.',
    'line_without_quantity' => 'Cada línea necesita más de cero recibido. Quita las líneas que no llegaron.',
    'void_only_confirmed' => 'Solo se puede anular una compra confirmada. Un borrador se elimina.',
    'void_goods_moved' => 'Parte de esta mercancía ya se vendió, se movió o se dio de baja. Anula eso primero, o pide a un administrador que corrija la compra.',
    'correct_only_confirmed' => 'Solo se puede corregir una compra confirmada. Un borrador se edita.',
];
