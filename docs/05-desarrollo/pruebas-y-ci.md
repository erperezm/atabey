# Tests and CI tiers (ADR 0020)

Checks run in three tiers, so a pull request gets an answer in minutes and the slow checks still run before anything reaches the server.

| Tier | When                                                             | What                                                                                                                                                                                                           | Workflow                                              |
| ---- | ---------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------- |
| 1    | Every pull request and every push to `main`                      | Commit messages, then only the parts that changed: frontend (lint, format, unit tests, build), backend (Pint, Larastan, PHPUnit on MariaDB), repository tooling tests. Documentation-only changes run nothing. | `ci.yml`                                              |
| 2    | Every night at 3:00 AM Santo Domingo time, and on demand         | End-to-end tests (Playwright) and the cPanel package build with its checks. A failure opens a GitHub issue dated that day.                                                                                     | `nightly.yml`                                         |
| 3    | Before publishing the release branch, and on version tags (`v*`) | Everything of tiers 1 and 2 on the whole code, plus the upgrade test. Publishing is blocked if any of it fails.                                                                                                | `release-checks.yml`, called by `publish-release.yml` |

The building blocks (`_frontend.yml`, `_backend.yml`, `_e2e.yml`, `_package.yml`) are reusable workflows, so each check is defined once and the tiers only choose when to call it.

## Tier 1: only what changed

`tools/ci/changed-areas.sh` compares the pull request (or the push) with its base and says which parts to run:

- Only `docs/**` and `*.md` changed: nothing runs. The commit message check still runs on pull requests (it costs seconds).
- `frontend/**`: the frontend job. `backend/**`: the backend job. `tools/**`, `package.json` and similar: the tooling tests.
- `docs/api/**` counts as backend, because the backend tests compare that file with the code.
- Anything under `.github/` or a file the script does not know runs everything. If the list of changed files cannot be worked out, everything runs: skipping a check by mistake is worse than running one too many.

The tests of the script are in `tools/ci/changed-areas.test.mjs`.

## Tier 2: nightly and on demand

- **Time.** The cron line at the top of `.github/workflows/nightly.yml` is the only place. GitHub reads cron in UTC. Santo Domingo is UTC-4 all year, so 3:00 AM is `0 7 * * *`. For another hour, add 4 to it. It runs on `main`.
- **On demand.**
  - Put the label **`run-e2e`** on a pull request to run tier 2 on its code. The workflow takes the label off when it starts, so it can be put again after new commits. The result is a comment on the pull request.
  - Or open Actions > Nightly > Run workflow.
- **Failures.** A scheduled or manual run that fails opens an issue titled `Nightly tests failed (YYYY-MM-DD)`, with the label `nightly-failure`, a summary and the link to the run (the Playwright report is attached to it for 7 days). A second failure the same day is added as a comment.

## Tier 3: release gate

- Running **Publish release branch** in `full` mode first runs `release-checks.yml`. If it fails, nothing is published. The `access-test` mode builds nothing and skips the checks.
- Pushing a tag like `v1.2.0` runs the same checks, so a tagged version is known to be good.

### The upgrade test

`npm run test:upgrade` (`tools/upgrade/upgrade-test.mjs`) rehearses what happens on the real server:

1. Builds the package of the previous release (the newest `vX.Y.Z` tag that is not the commit being tested) and of the new code.
2. Deploys the previous one with the real `tools/deploy/deploy.sh`, and installs it through the web installer API on an empty MariaDB database.
3. Adds a user, deploys the new package over it, changes `install.token` and runs the updater.
4. Checks the installer offers the update, that it reports the new version, that `/api/health` runs the new code, that users and migration history are kept, that every migration of the new version ran and that `.env` survived.

With no earlier release tag there is nothing to upgrade from: the test passes with a notice. To try it by hand, set `ATABEY_UPGRADE_FROM` to any commit or tag and give it an empty database (`ATABEY_UPGRADE_DB_NAME`, `ATABEY_UPGRADE_DB_USER`, `ATABEY_UPGRADE_DB_PASSWORD`; the header of the script lists the rest).

## Running the checks on your machine

| Check                        | Command                                                                    |
| ---------------------------- | -------------------------------------------------------------------------- |
| Backend                      | `cd backend && composer lint && composer analyse && composer test`         |
| Frontend                     | `cd frontend && npm run lint && npm test && npm run build`                 |
| End-to-end                   | `cd frontend && npm run e2e`                                               |
| cPanel package               | `npm run package && npm run test:package`                                  |
| Tooling (CI scripts, deploy) | `npm run test:tooling`                                                     |
| Upgrade                      | `npm run test:upgrade` (needs an empty database and an earlier tag or ref) |
