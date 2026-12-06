<?php

return [
    'token_missing' => 'The installer is not enabled. Create the file install.token in the core folder with a secret of at least 20 characters.',
    'invalid_token' => 'The installer token is not correct.',
    'too_many_attempts' => 'Too many wrong tokens. Wait a minute and try again.',
    'installer_locked' => 'The installer is closed. To open it for an update, change the content of install.token.',
    'not_installed' => 'Atabey is not installed yet.',
    'already_installed' => 'Atabey is already installed. Only an update can run now.',
    'requirements_failed' => 'This hosting does not meet the requirements. Fix the failed checks and try again.',
    'database_connection_failed' => 'Could not connect to the database. Check the host, port, name, user and password.',
    'database_not_empty' => 'The database already has tables. Use an empty database.',
    'cannot_write_env' => 'The .env file could not be written. Check the permissions of the core folder.',
    'cannot_write_record' => 'The installation record could not be written. Check the permissions of storage/app.',
    'install_failed' => 'The installation failed and was undone. Check storage/logs and try again.',
    'update_failed' => 'The update failed. Check storage/logs; the installed version was not changed.',
];
