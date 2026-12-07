# Scheduled task (cron)

Atabey needs **one** cron job that runs every minute (ATB-0.17). It runs Laravel's scheduler, which decides what is due: the delivery queue (WhatsApp, Telegram, email), automatic backups and future notices. Nothing else has to be created in cPanel.

## Creating it in cPanel

1. Open **Cron Jobs**.
2. In "Common Settings" choose **Once Per Minute (\* \* \* \* \*)**.
3. Paste the command the installer shows on its last screen, for example:

```
* * * * * cd '/homes3/youraccount/atabey_data' && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

4. Save. Go back to the installer and press **Check now**.

The path is the core folder (the private one, outside `public_html`). The PHP path is guessed from the PHP version selected in MultiPHP Manager (`/opt/cpanel/ea-phpNN/root/usr/bin/php`) or the usual `/usr/local/bin/php`. If your hosting shows another path in the Cron Jobs help text, use that one. It must be PHP 8.4 or newer.

## How the check works

The scheduler writes a small file, `storage/app/scheduler.heartbeat`, every minute with the time of its last two runs. The installer reads it and says:

| Message                             | Meaning                                                                                                  |
| ----------------------------------- | -------------------------------------------------------------------------------------------------------- |
| Running every minute                | It ran in the last three minutes and the last two runs were a minute apart.                              |
| Not run yet                         | Wait up to two minutes after saving the cron job, then check again.                                      |
| Ran before, not in the last minutes | The cron job stopped or was deleted.                                                                     |
| Runs less often than every minute   | The hosting plan imposes a longer minimum interval. Ask the provider; delivery of messages will be late. |

The check is `POST /api/install/scheduler` with the installer token (the same one the wizard already uses), so it works before anyone can sign in. A file is used instead of the database so it works at any point of the installation.

## For developers

Declare periodic work in `backend/routes/console.php` with `Schedule::...`. Do not create more cron jobs. Locally, run `php artisan schedule:work`.
