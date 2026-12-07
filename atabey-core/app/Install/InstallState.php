<?php

namespace App\Install;

/**
 * Where the installer stands. The browser shows a different screen for each state.
 */
enum InstallState: string
{
    /** There is no install.token file (or it is too short): nothing can start. */
    case TokenMissing = 'token_missing';

    /** Not installed yet. */
    case ReadyToInstall = 'ready_to_install';

    /** Installed, and the token is the one used last time: the installer is closed. */
    case Locked = 'locked';

    /** Installed, and the token was changed on purpose: an update may run. */
    case ReadyToUpdate = 'ready_to_update';
}
