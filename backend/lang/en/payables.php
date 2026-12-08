<?php

return [
    'has_payments' => 'This debt already has payments applied. Undo them first.',
    'below_paid' => 'The new total is lower than what was already paid to the supplier.',
    'not_open' => 'Only a debt that is still owed can change its due date.',
    'payment_already_voided' => 'This payment is already voided.',
    'payment_not_voided' => 'Only a voided payment can be deleted. Void it first.',
    'rate_missing' => 'There is no dollar rate for :date. Set it before paying in or for dollars.',
    'not_this_suppliers' => 'This debt does not belong to the supplier being paid.',
    'dollars_for_pesos_debt' => 'A debt in pesos cannot be paid in dollars.',
    'amount_positive' => 'The amount to apply must be more than zero.',
    'above_balance' => 'This is more than what is owed on the debt (:balance).',
    'already_settled' => 'This debt is already settled or cancelled.',
];
