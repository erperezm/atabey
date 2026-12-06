<?php

return [
    'token_missing' => 'El instalador no está habilitado. Crea el archivo install.token en la carpeta del núcleo con un secreto de al menos 20 caracteres.',
    'invalid_token' => 'El token del instalador no es correcto.',
    'too_many_attempts' => 'Demasiados tokens incorrectos. Espera un minuto e inténtalo de nuevo.',
    'installer_locked' => 'El instalador está cerrado. Para abrirlo y actualizar, cambia el contenido de install.token.',
    'not_installed' => 'Atabey todavía no está instalado.',
    'already_installed' => 'Atabey ya está instalado. Ahora solo se puede ejecutar una actualización.',
    'requirements_failed' => 'Este hosting no cumple los requisitos. Corrige las comprobaciones fallidas e inténtalo de nuevo.',
    'database_connection_failed' => 'No se pudo conectar a la base de datos. Revisa el host, el puerto, el nombre, el usuario y la contraseña.',
    'database_not_empty' => 'La base de datos ya tiene tablas. Usa una base de datos vacía.',
    'cannot_write_env' => 'No se pudo escribir el archivo .env. Revisa los permisos de la carpeta del núcleo.',
    'cannot_write_record' => 'No se pudo escribir el registro de instalación. Revisa los permisos de storage/app.',
    'install_failed' => 'La instalación falló y se deshizo. Revisa storage/logs e inténtalo de nuevo.',
    'update_failed' => 'La actualización falló. Revisa storage/logs; la versión instalada no cambió.',
];
