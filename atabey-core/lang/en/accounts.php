<?php

return [
    'code_under_parent' => 'The code of a sub-account starts with the code of its parent (:code) and is longer.',
    'system_protected' => 'This account is part of the standard chart. You can rename it or switch it off, but not delete it.',
    'has_children' => 'This account has sub-accounts. Delete or move them first.',
    'mapped' => 'This account does a job in the books (see the mapping or the expense categories). Point that job at another account first.',
    'mapping_inactive' => 'A switched-off account cannot be used. Switch it on first.',
    'mapping_type' => 'This job needs an account of type :type.',
    'line_one_side' => 'Each line is either a debit or a credit, with an amount above zero.',
    'entry_unbalanced' => 'The entry does not balance: debits :debits, credits :credits.',
    'period_closed' => 'The month :month is closed. Reopen it to post or undo anything dated in it.',
    'period_not_ended' => 'A month can only be closed once it has ended.',
    'period_already_closed' => 'This month is already closed.',
];
