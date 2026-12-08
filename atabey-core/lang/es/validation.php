<?php

/*
 | Spanish validation messages for the rules the app uses. Any rule missing here falls back to
 | English until it is added. Messages the Angular app shows come from here.
 */
return [
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'current_password' => 'La contraseña es incorrecta.',
    'different' => ':attribute y :other deben ser diferentes.',
    'email' => ':attribute debe ser un correo electrónico válido.',
    'in' => 'El valor de :attribute no es válido.',
    'max' => [
        'string' => ':attribute no puede tener más de :max caracteres.',
    ],
    'min' => [
        'string' => ':attribute debe tener al menos :min caracteres.',
    ],
    'password' => [
        'letters' => ':attribute debe contener al menos una letra.',
        'mixed' => ':attribute debe contener mayúsculas y minúsculas.',
        'numbers' => ':attribute debe contener al menos un número.',
        'symbols' => ':attribute debe contener al menos un símbolo.',
    ],
    'cedula' => 'La cédula no es válida: debe tener 11 dígitos y un dígito verificador correcto.',
    'rnc' => 'El RNC no es válido: debe tener 9 dígitos y un dígito verificador correcto.',
    'phone' => 'El teléfono no es válido. Usa un número dominicano (809, 829 o 849) o uno internacional que empiece con +.',
    'barcode' => 'El código de barras no es válido. Usa un valor EAN-13, UPC-A, EAN-8 o Code 128, sin espacios.',
    'margin_below_100' => 'El margen debe ser menor que 100 %.',
    'tax_id' => 'Escribe un RNC válido (9 dígitos) o una cédula (11 dígitos).',
    'required_if' => 'El campo :attribute es obligatorio.',
    'required' => 'El campo :attribute es obligatorio.',
    'string' => ':attribute debe ser texto.',

    'attributes' => [
        'current_password' => 'la contraseña actual',
        'email' => 'el correo',
        'language' => 'el idioma',
        'name' => 'el nombre',
        'password' => 'la contraseña',
    ],
];
