# Error log without SSH

The hosting has no console, so Atabey keeps its own log and shows the latest errors to the platform administrator (ATB-0.14).

## Where errors go

- The installer writes `LOG_STACK=daily` and `LOG_LEVEL=warning` to `.env`. Laravel then writes one file per day, `storage/logs/laravel-YYYY-MM-DD.log`, inside the core folder (outside `public_html`).
- It keeps the last 14 files (`LOG_DAILY_DAYS` changes that) and deletes older ones by itself.
- The core folder is not reachable from the web (see the package guide), so nobody else can read these files.

## The screen

`/admin/error-log` shows the newest errors first: date, level (`ERROR`, `CRITICAL`, `ALERT`, `EMERGENCY`), message and, folded, the stack trace. Warnings and notices are not shown.

The API behind it is `GET /api/admin/error-log?limit=50` (1 to 100). Only the platform administrator may call it; everyone else gets 403.

Only the end of each file (the last megabyte) is read, so a very large log does not slow the screen down. Messages are cut at 500 characters and details at 4000.

## Take care

Log entries can include data such as SQL fragments or file paths. That is why only the platform administrator sees them. Do not paste a whole entry in a public place.

## Pending

The menu entry and the sign-in guard for this screen arrive with login (ATB-1.1) and role permissions (ATB-2.4). Until then, open the address by hand once signed in.
