<?php

return [
    'invalid_code' => 'El código de emparejamiento es incorrecto, ya se usó o venció.',
    'not_pairable' => 'Solo un agente que aún no está emparejado puede recibir un código nuevo.',
    'already_revoked' => 'El agente ya estaba desconectado.',
    'agent_not_paired' => 'Elige un agente de impresión emparejado.',
    'job_not_taken' => 'El agente no está imprimiendo este trabajo.',
    'offline_subject' => 'Agente de impresión sin conexión: :agent',
    'offline_body' => 'El agente de impresión ":agent" de :project lleva :minutes minutos sin responder, así que las facturas enviadas a su impresora quedarán en espera. Revisa que su computadora esté encendida y tenga internet.',
    'agent_silent' => 'El agente tomó el trabajo y no respondió.',
    'problem_subject' => 'La factura :reference no se imprimió',
    'problem_expired' => 'La factura :reference no se imprimió: la impresora :agent no la tomó en 10 minutos. Revisa que el agente de impresión esté funcionando y vuelve a imprimirla.',
    'problem_failed' => 'La factura :reference no se pudo imprimir en :agent después de varios intentos. Revisa la impresora y vuelve a imprimirla.',
    'problem_reason' => 'Último problema: :error',
];
