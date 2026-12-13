<?php

return [
    'has_payments' => 'Esta deuda ya tiene pagos aplicados. Deshazlos primero.',
    'below_paid' => 'El nuevo total es menor que lo ya pagado al suplidor.',
    'not_open' => 'Solo una deuda que aún se debe puede cambiar su fecha de vencimiento.',
    'payment_already_voided' => 'Este pago ya está anulado.',
    'payment_not_voided' => 'Solo se puede eliminar un pago anulado. Anúlalo primero.',
    'rate_missing' => 'No hay tasa del dólar para el :date. Defínela antes de pagar en dólares o deudas en dólares.',
    'not_this_suppliers' => 'Esta deuda no es del suplidor al que se le paga.',
    'dollars_for_pesos_debt' => 'Una deuda en pesos no se puede pagar en dólares.',
    'amount_positive' => 'El monto a aplicar debe ser mayor que cero.',
    'above_balance' => 'Es más de lo que se debe en la deuda (:balance).',
    'already_settled' => 'Esta deuda ya está saldada o cancelada.',
];
