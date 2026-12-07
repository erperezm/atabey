# Deploying with GitHub Actions

Two workflows upload Atabey to the cPanel server over SSH. Both are manual: nothing deploys by itself.

| Workflow              | What it does                                                                                                                    |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| `Deploy access check` | Creates `claudeWasHere.txt` in both deploy folders and nothing else. Run it first, to prove the connection and the permissions. |
| `Deploy to cPanel`    | Builds the package ([paquete-cpanel.md](paquete-cpanel.md)) and uploads it.                                                     |

## Folders on the server

The home folder is `/homes3/quarsec`.

| Package folder  | Server folder                        | Visible on the web |
| --------------- | ------------------------------------ | ------------------ |
| `atabey-public` | `/homes3/quarsec/public_html/atabey` | Yes                |
| `atabey-core`   | `/homes3/quarsec/atabey_data`        | No                 |

Both folders must already exist. The deploy writes the private folder path into `api/index.php`, so there is nothing to edit by hand.

## Secrets to add

In GitHub: **Settings > Secrets and variables > Actions > New repository secret**. The key never goes in the repository.

| Secret            | Required                | Value                                                                                                                                                                                                                     |
| ----------------- | ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `SSH_HOST`        | yes                     | `116.202.250.8`                                                                                                                                                                                                           |
| `SSH_USER`        | yes                     | `quarsec`                                                                                                                                                                                                                 |
| `SSH_PORT`        | yes                     | SSH port of the server (usually `22`)                                                                                                                                                                                     |
| `SSH_PRIVATE_KEY` | yes                     | Private key in OpenSSH format (the whole text, including the `BEGIN` and `END` lines). Its public half must be authorised for the user in cPanel (**SSH Access > Manage SSH Keys**). Use a key made only for this deploy. |
| `SSH_PASSPHRASE`  | only if the key has one | Passphrase of the key                                                                                                                                                                                                     |
| `SSH_KNOWN_HOSTS` | recommended             | Output of `ssh-keyscan -p <port> 116.202.250.8` run from a computer you trust. It pins the server identity. Without it, the workflow trusts the key it sees on that run and shows a warning.                              |

## First time

1. Add the secrets.
2. Run **Deploy access check**. Look for `claudeWasHere.txt` in both folders, then delete the files.
3. Run **Deploy to cPanel**, type `deploy` to confirm, and set `base_href`: `/` when the (sub)domain points at `public_html/atabey`, or `/atabey/` when the site is served from a sub-folder of the domain.
4. Create `install.token` in `/homes3/quarsec/atabey_data` and follow [the web installer](instalador-web.md).

## What a deploy touches

- The public folder is replaced by the new build (`--delete`).
- The private folder gets the new code and dependencies. These are never overwritten or deleted: `.env`, `install.token` and everything in `storage/` (logs, uploads and the installation record). The cached config `bootstrap/cache/config.php` is removed, so the new version starts clean; the updater caches it again.
- The folders `storage/` and `bootstrap/cache/` are created on the first deploy only.
- The database is not touched. After each deploy, change the content of `install.token` and open `/install` to apply the new migrations.

Optional hardening: the workflow runs in the GitHub environment `production`. In **Settings > Environments > production** you can require an approval before it runs, or keep the secrets there instead of at repository level.

The server needs `rsync`. The workflow checks it before uploading anything.
