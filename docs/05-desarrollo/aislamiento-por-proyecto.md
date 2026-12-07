# Project isolation (ADR 0007)

Every business record belongs to exactly one project, and the server guarantees that data of project A never mixes with project B. This is enforced in four layers, so a mistake in one still cannot leak data.

## 1. Memberships

- `projects` holds the projects. `project_user` holds the memberships: one row per user and project with a `role` (`viewer`, `operator` or `admin`, see `App\Projects\ProjectRole`). A person can be admin in project A and viewer in B.
- Even a platform administrator needs a membership to read project data: their power is creating projects and users.

## 2. The route

Everything a project owns lives under `/api/projects/{project}/...`. Add new endpoints inside the group in `routes/api.php`:

```php
Route::prefix('projects/{project}')
    ->middleware(['auth:sanctum', 'project.member'])
    ->group(function (): void {
        Route::get('/products', [ProductController::class, 'index']);
    });
```

`EnsureProjectMember` runs before route model binding. A project the user cannot enter answers `403`, whether it exists or not, so ids cannot be probed. On success the project becomes the **current project** (`App\Projects\CurrentProject`) and `{project}` is replaced by the `Project` model.

## 3. The model

A table of a project gets `project_id` and composite unique indexes that start with it:

```php
$table->foreignId('project_id')->constrained()->cascadeOnDelete();
$table->string('code', 30);
$table->unique(['project_id', 'code']);
```

The model uses the `BelongsToProject` trait:

- Every query is filtered by the current project (`ProjectScope`). With no current project the query returns nothing: forgetting to set one can never leak data.
- On create, `project_id` is taken from the current project. A `project_id` sent by the client is ignored; a different one is refused.
- `project_id` can never change afterwards.
- Outside a request (jobs, seeders, tests) use `app(CurrentProject::class)->runAs($project, fn () => ...)`.
- To read across projects on purpose, use `withoutGlobalScope(ProjectScope::class)` and say why in a comment.

`ProjectModelConventionTest` fails if a model whose table has `project_id` does not use the trait.

## 4. Foreign keys

Validate every id that comes from the client with `ExistsInProject` instead of `exists:`, so project A can never link to a record of project B:

```php
'product_id' => ['required', new ExistsInProject('products')],
```

## Testing a new endpoint

Add one line to the endpoint's test, with the `AssertsProjectIsolation` trait:

```php
$this->assertProjectIsolated('GET', '/api/projects/{project}/products');
```

It proves that a member of another project and an anonymous caller cannot reach the endpoint. `ProjectEndpointIsolationTest` shows the whole chain (list, create, ignored `project_id`, rejected foreign key) on a test-only table.

Tests that touch the database use `Tests\Concerns\RefreshesDatabase` instead of Laravel's `RefreshDatabase`: it also creates the test-only tables in `tests/Support/migrations`, which are never part of the delivered package.
