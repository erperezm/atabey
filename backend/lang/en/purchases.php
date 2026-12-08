<?php

return [
    'already_confirmed' => 'This purchase is already confirmed.',
    'not_draft' => 'Only a draft purchase can be changed or deleted.',
    'not_yours' => 'Only who created this draft, or an admin, can change it.',
    'product_inactive' => 'This product is switched off and cannot be bought.',
    'packaging_of_other_product' => 'That packaging belongs to another product.',
    'expiry_required' => 'This product tracks expiry, so the line needs an expiry date before the purchase is confirmed.',
    'location_inactive' => 'That location, or its warehouse, is switched off.',
    'line_not_of_purchase' => 'That line does not belong to this purchase.',
    'expense_not_of_purchase' => 'That expense does not belong to this purchase.',
    'product_without_weight' => 'That product has no weight set, so it cannot be used to share expenses by weight.',
    'nothing_to_prorate_by_value' => 'Every line costs nothing, so the expenses cannot be shared by value.',
    'percent_must_be_100' => 'The percentages of the lines must add up to 100.',
    'line_without_quantity' => 'Every line needs more than zero received. Remove the lines that did not arrive.',
    'void_only_confirmed' => 'Only a confirmed purchase can be voided. A draft is deleted instead.',
    'void_goods_moved' => 'Part of these goods was already sold, moved or written off. Void those first, or ask an admin to correct the purchase.',
    'correct_only_confirmed' => 'Only a confirmed purchase can be corrected. A draft is edited instead.',
];
