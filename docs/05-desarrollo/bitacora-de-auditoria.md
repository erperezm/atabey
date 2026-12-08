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

## Reading it

Reads are limited to the current project, like every project table (ADR 0007): with no project selected nothing is visible. The screen to browse and filter it is ATB-9.4.

Tests: `tests/Feature/Audit/AuditLogTest.php`.
