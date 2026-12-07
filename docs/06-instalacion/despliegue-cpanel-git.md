# Deploying with cPanel Git Version Control

GitHub Actions cannot reach the server over SSH (the connection times out), so the deploy goes the other way: Actions builds the package and publishes it to the branch `release`, and cPanel's **Git Version Control** pulls that branch and copies the files. No SSH, no passwords in GitHub.

```
main ──(Publish release branch, manual)──> release ──(cPanel clone + .cpanel.yml)──> live folders
```

## Folders on the server

The home folder is `/homes3/quarsec`.

| Package folder                      | Server folder                        | Visible on the web |
| ----------------------------------- | ------------------------------------ | ------------------ |
| `atabey-public`                     | `/homes3/quarsec/public_html/atabey` | Yes                |
| `atabey-core`                       | `/homes3/quarsec/atabey_data`        | No                 |
| (the clone of the `release` branch) | `/homes3/quarsec/atabey_repo`        | No                 |

## What is in the `release` branch

`.cpanel.yml` (what cPanel runs), `deploy.sh` (the copy logic, tested in `tools/deploy`), a `MODE` file and, in `full` mode, the folders `atabey-public` and `atabey-core`. Each publish adds a commit on top: the branch is never rewritten, because cPanel pulls it.

`MODE` says what `deploy.sh` does:

- `access-test`: only creates `claudeWasHere.txt` in both live folders. Nothing else is copied or changed.
- `full`: copies the application. It never overwrites `.env`, `install.token` or anything in `storage/`, deletes files of the old version, and removes the cached config so the new version starts clean (the updater at `/install` caches it again). The database is not touched.

The public part is built with the private core path already set in `api/index.php`.

## First time

1. In GitHub: **Actions > Publish release branch > Run workflow**, mode `access-test`. This creates the `release` branch.
2. In cPanel: **Git Version Control > Create**, with **Clone a Repository** on:
   - Clone URL: `https://github.com/erperezm/atabey.git` (the repository is public, no credentials are needed)
   - Repository Path: `atabey_repo`
   - Repository Name: `Atabey`
3. Open the repository (**Manage**), check that the branch is `release`, and press **Deploy HEAD Commit**. Look for `claudeWasHere.txt` in `public_html/atabey` and in `atabey_data`, then delete both files.
4. In GitHub, run **Publish release branch** again with mode `full` and the right `base_href` (`/` when the (sub)domain points at `public_html/atabey`, `/atabey/` when the site is served from a sub-folder of the domain).
5. In cPanel, **Manage > Update from Remote**, then **Deploy HEAD Commit**.
6. Create `install.token` in `/homes3/quarsec/atabey_data` and follow [the web installer](instalador-web.md).

## Every later release

Run **Publish release branch** (`full`), then in cPanel **Update from Remote** and **Deploy HEAD Commit**. After each deploy, change the content of `install.token` and open `/install` to apply the new migrations.

## Optional: let GitHub trigger the deploy

Instead of the two cPanel buttons, the workflow can call the cPanel API (`VersionControl/update` and `VersionControlDeployment/create`) over HTTPS when you tick **auto_deploy**. It needs three secrets in **Settings > Secrets and variables > Actions > Secrets**:

| Secret         | Value                                                                                                         |
| -------------- | ------------------------------------------------------------------------------------------------------------- |
| `CPANEL_HOST`  | The host name of the cPanel server, as used to sign in (without `https://` or the port)                       |
| `CPANEL_USER`  | `quarsec`                                                                                                     |
| `CPANEL_TOKEN` | An API token created in cPanel: **Security > Manage API Tokens**. Give it the shortest expiry that suits you. |

The token travels in a header, never in a URL, and is never written to the repository. This path needs port 2083 of the server to be reachable from GitHub; if it is not, keep using the buttons.
