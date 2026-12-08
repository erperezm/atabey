<?php

return [
    'insufficient' => 'No hay suficiente existencia: :available disponible, :requested solicitado.',
    'location_inactive' => 'Esa localización, o su almacén, está desactivada y no puede recibir existencia.',
    'location_has_stock' => 'Esta localización todavía tiene existencia. Trasládala primero.',
    'warehouse_has_stock' => 'Este almacén todavía tiene existencia. Trasládala primero.',
    'same_warehouse' => 'Las dos localizaciones deben ser del mismo almacén. Mover entre almacenes es un traslado con mercancía en tránsito.',
    'other_warehouse' => 'Elige otro almacén. Dentro de un mismo almacén, mueve la mercancía entre sus localizaciones.',
    'warehouse_inactive' => 'Ese almacén está desactivado y no puede recibir mercancía.',
    'not_in_transit' => 'Esta mercancía no está en tránsito.',
    'location_of_other_warehouse' => 'Esa localización es de otro almacén.',
    'expired_batch' => 'Este lote venció el :date y no se puede vender. Dalo de baja como merma.',
    'count_duplicate_line' => 'Cada lote se puede contar una sola vez por localización.',
    'void_not_possible' => 'Solo se puede anular un traslado hecho o recibido. La mercancía en tránsito se cancela.',
    'void_goods_moved' => 'La mercancía ya no está donde llegó. Anula primero lo que se hizo con ella.',
    'delete_only_voided' => 'Solo se puede eliminar un traslado anulado. Anúlalo primero.',
];
