<?php

return [
    'packaging_mismatch' => 'That packaging does not belong to the product.',
    'price_missing' => ':product has no price. Type one for the line.',
    'price_forbidden' => 'You may not change the price of a product.',
    'discount_forbidden' => 'You may not give discounts.',
    'not_enough' => 'Not enough stock of :product: :available available, :requested requested.',
    'allocation_unavailable' => 'That batch has no stock in the warehouse of the sale.',
    'allocation_short' => 'That batch only has :available available, :requested requested.',
    'allocation_total' => 'The batches add up to :given but the line needs :expected.',
    'customer_required' => 'A sale on credit needs a customer.',
    'customer_inactive' => 'That customer is not active.',
    'warehouse_inactive' => 'That warehouse is not active.',
    'already_voided' => 'This sale was already voided.',
    'delete_only_voided' => 'Only a voided sale can be deleted. Void it first.',
    'correct_voided' => 'A voided sale cannot be corrected.',
];
