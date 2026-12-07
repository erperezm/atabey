<?php

namespace App\Scheduling;

/** The cron line that runs Laravel's scheduler, ready to paste in cPanel (ATB-0.17). */
final class CronCommand
{
    /** `* * * * *` = every minute. Output is discarded; the heartbeat shows whether it works. */
    public static function forThisServer(): string
    {
        return sprintf(
            '* * * * * cd %s && %s artisan schedule:run >> /dev/null 2>&1',
            escapeshellarg(base_path()),
            self::phpBinary(),
        );
    }

    /**
     * The command-line PHP of this hosting. The web server runs another binary (`lsphp`, `php-fpm`),
     * so on cPanel it is derived from the selected `ea-phpNN` version; otherwise the usual path.
     */
    public static function phpBinary(string $webBinary = PHP_BINARY): string
    {
        if (preg_match('#^(/opt/cpanel/ea-php\d+)/#', $webBinary, $m)) {
            return $m[1].'/root/usr/bin/php';
        }

        return '/usr/local/bin/php';
    }
}
