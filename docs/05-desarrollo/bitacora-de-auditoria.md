# Audit log

Every create, change and delete of an audited record is written down automatically, so nobody has to remember (ATB-9.3). It uses [spatie/laravel-activitylog](https://github.com/spatie/laravel-activitylog) with our own model in `backend/app/Audit`.

## What an entry holds

| Column / field      | Meaning                                                                            |
| ------------------- | ---------------------------------------------------------------------------------- |
| `project_id`        | Project the entry belongs to; empty for platform events (e.g. deactivating a user) |
| `causer`            | The user who did it (the signed-in user)                                           |
| `event`             | `created`, `updated`, `deleted`, or a named event such as `member_added`           |
| `subject`           | The record it is about (type and id)                                               |
| `attribute_changes` | `attributes` (after) and `old` (before); only the fields that changed              |
| `properties`        | Extra data for named events (role, user…)                                          |
| `created_at`        | When                                                                               |

## Auditing a model

Add the `App\Audit\Audited` trait. It logs every create, change and delete, only the fields that changed, and leaves out passwords, tokens and timestamps. A model can hide more with `auditExcept()` and rename its log with `auditLogName()`. A `ProjectModelConvention`-style test (`AuditLogTest`) fails if a project-owned model, `User` or `Project` lacks the trait.

**Never use a mass `Model::query()->update()` or `->delete()` on an audited model**: Eloquent skips the model events then, so nothing is recorded. Load the record and call `save()` or `delete()`. This is checked in code review.

Things the automatic logging cannot see are written by hand with `activity('name')->performedOn($model)->event('name')->withProperties([...])->log('text')`. Membership changes (`Members`) do it, because they live in a pivot table.

Already audited: `Project` (including its settings), `User` (activation, name, language…), `DailyRate`, and every membership change.

## Nobody can change it

- `App\Audit\Activity` throws `AuditLogIsAppendOnly` on saving over an entry or deleting one.
- Its query builder (`AppendOnlyBuilder`) refuses mass `update`, `delete`, `forceDelete` and `upsert`.
- `activitylog:clean` is replaced by a no-op (`KeepEverything`), so even a scheduled clean removes nothing.
- No API route writes to it, and `activity_log.project_id` has no foreign key, so deleting a project does not cascade into the log.

At the database level the application user can still write the table; the protections above are in the application. Backups include a project's entries and restore them with `INSERT IGNORE`, so restoring into a database that still has them does not fail.

## Reading it (ATB-9.4)

Reads are limited to the current project, like every project table (ADR 0007): with no project selected nothing is visible. Only whoever holds `audit.view` (the project admin) can read it.

| Call                                            | Does                                                               |
| ----------------------------------------------- | ------------------------------------------------------------------ |
| `GET /api/projects/{project}/audit-log`         | Entries, newest first, paginated (`page`, `per_page` up to 100)    |
| `GET /api/projects/{project}/audit-log/options` | Users, modules and actions that appear in the log, for the filters |

Filters (all optional): `user` (id), `from` and `to` (`YYYY-MM-DD`, whole days in America/Santo_Domingo), `module` (the log name), `action` (the event), and `subject_type` with `subject_id` for the history of one record. The API shows each model by a short name (`project`, `user`, `daily_rate`), registered in `App\Audit\AuditedModels::MAP`, never by class name; a test fails if an audited model is missing from it.

Each entry answers `id`, `date`, `user`, `module`, `action`, `description`, `subject {type, id}`, `old`, `new` and `properties`.

Angular: `/projects/:id/audit-log` (filters, entries with the fields before and after, pages), linked from the project home to those with `audit.view`. A record's own screen can show its history with `<app-record-history [projectId] type="project" [id]>`; the project settings screen does. It shows nothing to anyone without the permission.

Tests: `AuditLogTest` and `AuditLogBrowseTest`, the specs of `AuditLogPage` and `RecordHistory`, and `e2e/audit-log.e2e.ts`.
