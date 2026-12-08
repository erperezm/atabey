<?php

return [
    'default_reasons' => ['Expired', 'Damaged', 'Spilled', 'Lost', 'Other'],
    'reason_in_use' => 'This reason has shrinkage records. It cannot be deleted.',
    'not_enough' => 'There is not enough stock in that location: :available available, :requested requested.',
    'already_voided' => 'This write-off was already voided.',
    'delete_only_voided' => 'Only a voided write-off can be deleted. Void it first.',
];
