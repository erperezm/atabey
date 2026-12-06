# cPanel delivery package

Atabey is delivered as a ready-made zip that you upload by hand. It needs no SSH, no Composer and no Node on the server. The zip holds two folders:

| Folder           | Where it goes                                                                        | What it is                                       |
| ---------------- | ------------------------------------------------------------------------------------ | ------------------------------------------------ |
| `atabey-public/` | `public_html` (or a sub-folder such as `public_html/atabey`)                         | The Angular app, `.htaccess` and `api/index.php` |
| `atabey-core/`   | A private folder **outside** `public_html`, for example `/home/youruser/atabey-core` | The Laravel API with its `vendor` folder         |

Nothing private is inside `atabey-public`: the only PHP file there is `api/index.php`, which loads the core from the path you choose.

## Build the package

```bash
npm run package                          # app in the root of the domain
npm run package -- --base-href /atabey/  # app in a sub-folder
```

The result is in `dist/`: the two folders and `atabey-<version>.zip`. Requirements on the build machine: Node 22, PHP 8.4, Composer 2 and `zip`. CI also builds it on every pull request and keeps the zip as a downloadable artifact.

`npm run test:package` checks the result: nothing private in `atabey-public`, production dependencies only in the core, the writable folders, the `VERSION` file and the zip contents.

## Install (first time)

1. Unzip on your computer and upload `atabey-core/` to a private folder outside `public_html`.
2. Upload the content of `atabey-public/` to `public_html` (or to the sub-folder you built it for). Keep the hidden file `.htaccess`.
3. Choose where the core lives: open `public_html/api/index.php` and set `ATABEY_CORE_PATH` at the top, for example `'/home/youruser/atabey-core'`. This is the only place to configure. When it is left empty, the core is expected at `<home>/atabey-core`, next to `public_html`.
4. Make these folders of the core writable by the web server (cPanel File Manager, permissions `755`, or `775` if the host needs it): `storage/` and `bootstrap/cache/` with everything inside.
5. Create an empty MariaDB database and its user in cPanel.
6. Create the file `install.token` in the core folder with a secret of at least 20 characters, then open `https://your-site/install` and follow the wizard. See [the web installer](instalador-web.md).

## Updates

Upload the new `atabey-core/` over the old one (keep your `.env`, `install.token` and the content of `storage/`) and the new `atabey-public/` over `public_html`. Keep your edit of `ATABEY_CORE_PATH`. Then change the content of `install.token` and open `/install` to run the updater, which applies only the new database migrations. See [the web installer](instalador-web.md).

## Sub-folder installs

Build with `--base-href /folder/` and upload to `public_html/folder`. The same Angular build works in any folder; only `<base href>` in `index.html` changes, and the build does it for you. The API and translation files are requested relative to that base, so no other setting is needed.

## How routing works

`.htaccess` in the public part:

1. `/api/...` and `/sanctum/...` go to `api/index.php` (Laravel), never to Angular.
2. Real files (JavaScript, CSS, translations, images) are served as they are.
3. Every other URL returns `index.html`, so Angular handles the route and a page reload works.

## Security notes

- `atabey-core/.htaccess` refuses every request. If the core is uploaded inside `public_html` by mistake, the web server still does not serve it; move it out anyway.
- The configuration is not cached in the package. The installer creates `.env` and caches it.
- Hidden files (`.htaccess`, `.env`) are never served.
