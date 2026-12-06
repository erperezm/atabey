# Web installer and updater

Atabey installs and updates from the browser, because the target hosting has no SSH. The installer lives at `https://your-site/install` (in a sub-folder install, `https://your-site/folder/install`). The Laravel side is `routes/install.php`, served under `/api/install`; the Angular wizard is `frontend/src/app/features/install`.

## The token

Nothing starts without a secret that only someone with file access to the server can create.

1. Create the file `install.token` in the **core** folder (outside `public_html`).
2. Put one line in it: a secret of at least 20 characters.
3. Open `/install` and type the same secret in the first step.

The secret travels in the `X-Install-Token` header. Wrong guesses are limited to 10 per minute per IP address (the counter lives in the file cache, because the database may not exist yet). `install.token` is ignored by Git and never copied to `.env`.

## States

| State              | Meaning                                           | What the page shows |
| ------------------ | ------------------------------------------------- | ------------------- |
| `token_missing`    | No `install.token`, or shorter than 20 characters | How to create it    |
| `ready_to_install` | Not installed yet                                 | The wizard          |
| `locked`           | Installed, and the token has not changed since    | A closed notice     |
| `ready_to_update`  | Installed, and the token content changed          | The updater         |

The installer remembers the last run in `storage/app/installed.json` (version, dates and a SHA-256 fingerprint of the token, never the token itself). Changing the content of `install.token` is the deliberate act that opens the installer again.

## First installation

The wizard has four steps: token, requirements, database and administrator.

- **Requirements:** PHP 8.4 or newer, the PHP extensions `ctype`, `fileinfo`, `json`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `tokenizer` and `xml`, write access to `storage/` (and its sub-folders) and `bootstrap/cache/`, and a core folder where `.env` can be created.
- **Database:** host, port, name, user and password of an **empty** database. The test connects and refuses a database that already has tables. Connection errors are generic on purpose: the driver message can reveal the user or the host.
- **Administrator:** application URL, default language and the first platform administrator (password of at least 10 characters, with letters and numbers).

When you press Install the server, in this order:

1. Checks the requirements and the database again.
2. Generates `APP_KEY`.
3. Runs all migrations (`migrate --force`).
4. Creates the platform administrator (`users.is_platform_admin = true`).
5. Writes `.env` from `.env.example` (mode `0600`) with production values: `APP_ENV=production`, `APP_DEBUG=false`, the database, `SANCTUM_STATEFUL_DOMAINS` taken from the application URL, `SESSION_SECURE_COOKIE` when the URL is https, and database-backed sessions and cache with a synchronous queue (ADR 0010).
6. Caches the configuration (`config:cache`).
7. Writes `storage/app/installed.json`, which locks the installer.

If any step fails after the database was touched, the migrations are reverted and the `.env` created here is deleted, so the installation can be tried again. Details go to `storage/logs`; the browser only gets a translated message.

## Updating

1. Upload the new core and public folders over the old ones, keeping `.env`, `install.token` and `storage/`.
2. Change the content of `install.token` (any new secret of 20 or more characters).
3. Open `/install`: the page shows the installed version and the uploaded one. Enter the new token and press Update.

The updater runs only the migrations that have not run yet, refreshes the cached configuration, records the new version and locks again. The uploaded version comes from the `VERSION` file that the package build writes in the core, so uploading a core always brings its own version number, even when an old cached configuration is still in place.

## API

All endpoints are under `/api/install` and answer JSON with `code` and a translated `message` on errors (`Accept-Language`).

| Method and path      | Token | Purpose                                             |
| -------------------- | ----- | --------------------------------------------------- |
| `GET /status`        | no    | State, uploaded version, installed version          |
| `POST /requirements` | yes   | Requirement checks (also proves the token)          |
| `POST /database`     | yes   | Tests the connection and that the database is empty |
| `POST /`             | yes   | Runs the installation                               |
| `POST /update`       | yes   | Runs the update                                     |

These routes do not use the `api` middleware group: no session, CSRF or cache table is needed, because none of them exist before the installation.
