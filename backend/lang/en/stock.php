<?php

return [
    'insufficient' => 'There is not enough stock: :available available, :requested requested.',
    'location_inactive' => 'That location, or its warehouse, is switched off and cannot receive stock.',
    'location_has_stock' => 'This location still holds stock. Move it out first.',
    'warehouse_has_stock' => 'This warehouse still holds stock. Move it out first.',
    'same_warehouse' => 'Both locations must be in the same warehouse. Moving between warehouses is a transfer with goods in transit.',
    'other_warehouse' => 'Choose another warehouse. Inside one warehouse, move the goods between its locations.',
    'warehouse_inactive' => 'That warehouse is switched off and cannot receive goods.',
    'not_in_transit' => 'These goods are not in transit.',
    'location_of_other_warehouse' => 'That location belongs to another warehouse.',
    'expired_batch' => 'This batch expired on :date and cannot be sold. Write it off as shrinkage instead.',
    'count_duplicate_line' => 'Each batch can be counted only once per location.',
    'void_not_possible' => 'Only a transfer that was made or received can be voided. Goods in transit are called back instead.',
    'void_goods_moved' => 'The goods are no longer where they arrived. Void what was done with them first.',
    'delete_only_voided' => 'Only a voided transfer can be deleted. Void it first.',
];
