# Project backup

A project admin can download the data of one project as a SQL script (ATB-0.16). It complements the hosting's own backups; it does not replace them. The code is in `backend/app/Backup`.

## Using it

`GET /api/projects/{project}/backup` answers a file named `atabey-<project>-<date>-<time>.sql`. Only an admin of that project may call it (viewers and operators get 403, like any other project route).

The Angular button arrives with the project settings screen (ATB-2.6).

## What the script holds

- The `projects` row and its memberships (`project_user`).
- Every row of every table that has a `project_id` column. This follows the isolation convention (ADR 0007), so **a new business table is included automatically**. Child tables (for example invoice lines) must carry `project_id` too.
- Rows of other projects are never read.
- Users are not included: their accounts belong to the platform. Memberships keep the user ids, so a restore needs those users to exist.

It uses plain `INSERT` statements written by PHP, not `mysqldump`, which shared hosting often does not allow. Rows are read in chunks of 500 and streamed to the browser, so memory stays flat on large projects.

## Restoring

To put a project back, import the file in phpMyAdmin (cPanel) on the same database, after removing or emptying that project. The script turns foreign key checks off while it runs and back on at the end. It is not a way to copy a project to another server unless the same users exist there.

## Adding a table

Nothing to do: give the table a `project_id` column and it is in the next backup. `ProjectBackupTest` restores a script and compares the rows to catch problems with special characters, null values and large tables.
