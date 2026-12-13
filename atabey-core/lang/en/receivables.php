<?php

return [
    'has_payments' => 'This sale already has payments applied. Void them first.',
    'below_paid' => 'The new total is lower than what the customer already paid.',
    'not_open' => 'Only an invoice that is still owed can change its due date.',
    'payment_already_voided' => 'This payment is already voided.',
    'payment_not_voided' => 'Only a voided payment can be deleted. Void it first.',
    'till_payment' => 'This payment was taken when the sale was made. Void the sale instead.',
    'not_this_customers' => 'This invoice is not a credit invoice of the customer paying.',
    'already_settled' => 'This invoice is already settled or voided.',
    'amount_positive' => 'The amount to apply must be more than zero.',
    'above_balance' => 'This is more than what is owed on the invoice (:balance).',
];
