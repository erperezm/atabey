# Managing projects

Story ATB-2.1. Only the **platform administrator** (the `is_platform_admin` flag on the user) creates, edits and archives projects. It is separate from the per-project roles (viewer, operator, admin), and it does not make them a member: who works in a project is decided with memberships (ATB-2.2).

## What a project holds

`name`, `description`, `tax_id` (RNC with 9 digits or cédula with 11; dashes are accepted and removed), `address` and `base_currency` (`DOP` or `USD`, default `DOP`). The logo arrives with ATB-3.5.

## API (all behind `platform.admin`)

| Call                                         | Does                                                          |
| -------------------------------------------- | ------------------------------------------------------------- |
| `GET /api/admin/projects`                    | Lists projects; archived ones only with `?include_archived=1` |
| `POST /api/admin/projects`                   | Creates one (`name` and `base_currency` required)             |
| `GET /api/admin/projects/{project}`          | Shows one                                                     |
| `PATCH /api/admin/projects/{project}`        | Changes only the fields sent                                  |
| `POST /api/admin/projects/{project}/archive` | Archives it                                                   |
| `POST /api/admin/projects/{project}/restore` | Brings it back                                                |

## Archived projects

An archived project is read-only: members can still read it and download its backup, but any request that would change it answers **423 Locked** (`EnsureProjectMember`, translated message `errors.project_archived`). It leaves the user's project list (`projects` in `GET /api/user`) so it will not appear in the selector (ATB-2.3). Nothing is deleted.

## Angular

Platform admins get a "Projects" entry in the menu: `/admin/projects` (list, show archived, archive and restore), `/admin/projects/new` and `/admin/projects/:id`. Tests: `Admin/ProjectAdminTest`, the specs next to each file and `e2e/projects.e2e.ts`.

## API resources

Resources are returned as is, not wrapped in `{"data": …}` (`JsonResource::withoutWrapping()` in `AppServiceProvider`).

## Members and roles (ATB-2.2)

One role per user and project (`project_user.role`: `viewer`, `operator` or `admin`). The same person can be admin in A, operator in B and absent from C.

Who may manage members: the platform admin (even without a membership, because creating users is part of their job) and the **admin of that very project**. Everyone else, and a project that does not exist, get the same 403, so a project admin only ever manages their own projects. The check is the `project.manager` middleware (`EnsureProjectManager`); an archived project answers 423 to changes.

| Call                                           | Does                                                                                                                |
| ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| `GET /api/projects/{project}/members`          | Lists members with role and active flag                                                                             |
| `POST /api/projects/{project}/members`         | Adds someone: an existing user by `email` and `role`, or a new user with also `name` and a first `password` (min 8) |
| `PATCH /api/projects/{project}/members/{user}` | Changes the role                                                                                                    |

Rules: nobody is added twice (422 on `email`); a project always keeps at least one admin, so the last one cannot be demoted (422 on `role`). New users get a first password from the admin and can change it from their profile (ATB-1.3). Removing a member and deactivating users is ATB-2.5.

Each assignment, role change and removal goes to the audit log (see [Audit log](bitacora-de-auditoria.md)).

Angular: `/projects/:id/members` (list, change role, add member), linked from the projects list for the platform admin. Project admins reach it from the project selector when ATB-2.3 lands. Tests: `ProjectMembersTest`, the specs next to each file and `e2e/members.e2e.ts`.

## Choosing the active project (ATB-2.3)

Everything a project owns lives under `/projects/:id` in the Angular app, so **the address says which project is active**. `ActiveProject` (`core/projects`) reads it; on screens outside any project (the profile, for example) the last project seen stays active, starting with `last_project_id` from the sign-in answer.

- **Top bar:** `ProjectSelector` lists only the projects where the user has a role (`projects` in `GET /api/user`, which leaves out archived ones). With one project it just shows its name; the active name is always visible.
- **Switching** goes to `/projects/:id` of the other project. Its start page (`ProjectHomePage`) follows the address with `switchMap`: it clears what it showed and cancels the old request, so nothing of the previous project is shown or mixed in. Future project screens must read their project from the address the same way and reload on a change.
- **Start page:** `/` redirects to the last used project, or the first, via `homeRedirectGuard`; someone with no projects (the platform admin before creating the first) stays on the welcome screen.
- Opening a project tells the server (`GET /api/projects/{id}` stores `last_project_id`), so the next sign-in opens it.

Tests: the specs of `ActiveProject`, `homeRedirectGuard`, `ProjectSelector` and `ProjectHomePage`, and `e2e/active-project.e2e.ts`.

## Role permissions (ATB-2.4)

Each role is limited to its own actions, **enforced on the server**; the screens only hide what the user could not use.

**Catalog** (`App\Projects\Permissions`). Every module in `config('atabey.modules')` gets the actions below, plus a few fine-grained permissions. Roles are cumulative: an operator also holds everything a viewer does.

| Permission                                                         | Lowest role |
| ------------------------------------------------------------------ | ----------- |
| `<module>.view`                                                    | Viewer      |
| `<module>.create`, `.update`, `.void`                              | Operator    |
| `<module>.delete`, `.correct` (confirmed documents, ATB-9.5)       | Admin       |
| `cost.view`, `discount.give`                                       | Operator    |
| `stats.sales.view`, `stats.purchases.view`, `stats.inventory.view` | Viewer      |
| `stats.finance.view`, `members.manage`                             | Admin       |

**How it is stored.** `project_user.role` stays the source of truth. `PermissionSync` derives the spatie/laravel-permission tables (teams = project) from it: when a project is created, and whenever `Members` adds someone or changes a role. It is idempotent; `php artisan atabey:sync-permissions` rebuilds everything and runs on every update (`Installer::update`). The derived tables are left out of project backups (`ProjectDump::SKIPPED`), since they are rebuilt from the memberships.

**Using it.** Protect a route with `can:<permission>` after `project.member` (which selects the project's team), or authorize in a Policy with `$user->can('products.update')`. A new module only has to be added to `config('atabey.modules')` and run `atabey:sync-permissions`. Rules that depend on who owns the record (an operator edits only their own drafts, ATB-9.5) belong in each module's Policy.

`GET /api/projects/{project}` returns `permissions` for the caller. Angular: `ProjectPermissions` (`core/projects`) loads them for the active project and forgets them on a switch; `*appCan="'products.delete'"` shows an element only when granted.

Tests: `PermissionsTest` (catalog, role × permission matrix over HTTP, same user in two projects, role change, sync, backup), and the specs of `ProjectPermissions` and `CanDirective`. The matrix of every role × every action of each module is extended as the modules arrive.

## Deactivating users and removing members (ATB-2.5)

Users are **never deleted**: documents and audit entries keep their name. Two separate tools:

| Call (platform admin)                           | Does                                                                         |
| ----------------------------------------------- | ---------------------------------------------------------------------------- |
| `GET /api/admin/users`                          | Every user with status and number of projects                                |
| `POST /api/admin/users/{user}/deactivate`       | Blocks sign-in and ends open sessions                                        |
| `POST /api/admin/users/{user}/activate`         | Brings the user back                                                         |
| `DELETE /api/projects/{project}/members/{user}` | Project admin or platform admin: takes the user out of **that project only** |

Rules: nobody deactivates their own account, and the last active platform admin cannot be deactivated (422 on `user`). A project keeps at least one admin, so the last one cannot be removed. Removing a member drops their role in the project (permission tables included) and clears `last_project_id` when it pointed there.

Sessions: sign-in already refused inactive users; the `user.active` middleware (`EnsureUserIsActive`, after `auth:sanctum` on every authenticated route) answers 401 and closes the session of someone deactivated while signed in, so it stops on their next request.

Angular: `/admin/users` (menu "Users", platform admin only) and a "Remove" button per row in the members page, which asks for a second click. Tests: `UserDeactivationTest`, the specs of `UsersPage` and `MembersPage`, and `e2e/users.e2e.ts`.

## Project settings (ATB-2.6)

Defaults of the business, stored as columns of `projects` (one set per project). They are what prices, taxes, expense proration and expiry alerts will read as those modules arrive.

| Setting                | Values                                  | Default    |
| ---------------------- | --------------------------------------- | ---------- |
| `profit_method`        | `margin` or `markup`                    | `margin`   |
| `profit_percent`       | 0 to 1000 (margin: below 100)           | 30.00      |
| `itbis_rate`           | 0 to 100                                | 18.00      |
| `prices_include_itbis` | true or false                           | false      |
| `proration_method`     | `quantity`, `value`, `weight`, `manual` | `quantity` |
| `expiry_warning_days`  | 0 to 3650                               | 30         |

Margin is a share of the price (cost 70 and margin 30% give 100); markup is added to the cost (cost 70 and markup 30% give 91). A margin of 100% or more is refused because it would need an infinite price, also when switching back from a markup that was stored with a larger percentage.

API: `GET /api/projects/{project}/settings` for every member; `PATCH` for the project admin or the platform admin (`project.manager`, permission `settings.manage`), and only the fields sent change. An archived project answers 423. Percentages are returned as strings (`"30.00"`) to avoid float drift.

Angular: `/projects/:id/settings`, linked from the project home to those who hold `settings.manage`, with the project backup download. The logo upload arrives with ATB-3.5.

Tests: `ProjectSettingsTest`, the specs of `SettingsPage` and `ProjectHomePage`, and `e2e/settings.e2e.ts`.

## Daily exchange rate (ATB-2.7)

Pesos per US dollar for each day, per project. Documents in USD cannot be saved or confirmed until **today's** rate exists; each document keeps the rate it used, so changing a past rate never changes a document that already has its copy.

| Call                                                | Who                                                   | Does                                               |
| --------------------------------------------------- | ----------------------------------------------------- | -------------------------------------------------- |
| `GET /api/projects/{project}/exchange-rates`        | Every member                                          | Today's state, the latest 60 rates and the history |
| `GET /api/projects/{project}/exchange-rates/today`  | Every member                                          | `{date, rate, missing}`; the banner reads it       |
| `PUT /api/projects/{project}/exchange-rates/{date}` | Project admin or platform admin (`exchange_rate.set`) | Sets or changes the rate of a day (`rate` > 0)     |

Rules: today is in the time zone of the business (America/Santo_Domingo); a future day is refused (422), a past day can be corrected; setting the same value again records nothing. The value is stored with six decimals (`DECIMAL(15,6)`, `ExchangeRate`).

**History.** `DailyRate` is audited, so every set or change is in the audit log with the value before and after, who and when; `GET .../exchange-rates` reads the history from there. (ATB-2.7 first kept its own table, dropped when ATB-9.3 arrived.)

**Blocking USD.** Code that saves or confirms a USD document calls `DailyRates::requireToday()` first: it returns the `ExchangeRate` to copy into the document, or throws a validation error (`exchange_rate`, 422) while the rate is missing. `DailyRates::on($date)` reads any day.

Angular: `/projects/:id/exchange-rates` (form for those with `exchange_rate.set`, latest rates, history) and a banner under the top bar (`RateBanner`, fed by `ExchangeRateStatus`) while today's rate is missing, with a link for those who may set it.

Tests: `ExchangeRateTest`, the specs of `RateBanner`, `ExchangeRatesPage` and `ProjectHomePage`, and `e2e/exchange-rates.e2e.ts`.
