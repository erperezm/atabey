<?php

namespace Tests\Feature\Expenses;

use App\Expenses\DefaultExpenseCategories;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** Expense categories: the usual ones from the start, roles, uniqueness, isolation (ATB-5.8). */
class ExpenseCategoryTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $suffix = ''): string
    {
        return "/api/projects/{$this->project->id}/expense-categories{$suffix}";
    }

    private function make(string $name, ?Project $project = null): ExpenseCategory
    {
        return app(CurrentProject::class)->runAs(
            $project ?? $this->project,
            fn () => ExpenseCategory::query()->create(['name' => $name]),
        );
    }

    public function test_a_new_project_starts_with_the_usual_categories_in_the_language_of_its_creator(): void
    {
        $names = $this->as(ProjectRole::Viewer)->getJson($this->url())->assertOk()->json('*.name');

        $this->assertSame(['Electricity', 'Fuel', 'Internet and phone', 'Other', 'Rent', 'Salaries', 'Water'], $names);

        app()->setLocale('es');
        $spanish = Project::factory()->create();
        $this->assertSame('Alquiler', app(CurrentProject::class)->runAs($spanish, fn () => ExpenseCategory::query()->orderBy('id')->value('name')));
    }

    public function test_the_usual_categories_are_only_given_to_a_project_without_any(): void
    {
        app(DefaultExpenseCategories::class)->ensureFor($this->project);

        $this->assertSame(7, app(CurrentProject::class)->runAs($this->project, fn () => ExpenseCategory::query()->count()));
    }

    public function test_an_operator_adds_and_renames_a_category(): void
    {
        $this->as(ProjectRole::Operator);
        $id = $this->postJson($this->url(), ['name' => '  Insurance '])->assertCreated()->assertJsonPath('name', 'Insurance')->json('id');

        $this->patchJson($this->url("/{$id}"), ['name' => 'Insurance and taxes'])->assertOk()->assertJsonPath('name', 'Insurance and taxes');
    }

    public function test_the_name_is_required_and_unique_in_the_project_only(): void
    {
        $this->make('Insurance', Project::factory()->create());
        $this->as(ProjectRole::Operator);

        $this->postJson($this->url(), ['name' => ''])->assertJsonValidationErrors('name');
        $this->postJson($this->url(), ['name' => 'Rent'])->assertJsonValidationErrors('name');
        $this->postJson($this->url(), ['name' => 'Insurance'])->assertCreated();
    }

    public function test_a_viewer_reads_but_cannot_change_and_an_operator_cannot_delete(): void
    {
        $category = $this->make('Insurance');

        $this->as(ProjectRole::Viewer)->postJson($this->url(), ['name' => 'X'])->assertForbidden();
        $this->as(ProjectRole::Operator)->deleteJson($this->url("/{$category->id}"))->assertForbidden();
    }

    public function test_the_admin_deletes_an_unused_category_but_not_one_with_expenses(): void
    {
        $unused = $this->make('Insurance');
        $used = $this->make('Taxes');
        app(CurrentProject::class)->runAs($this->project, fn () => Expense::query()->insert([
            'project_id' => $this->project->id, 'expense_category_id' => $used->id, 'expense_date' => '2026-12-01',
            'description' => 'x', 'payment_terms' => 'cash', 'currency' => 'DOP', 'exchange_rate' => 1,
            'amount' => 10, 'amount_dop' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]));
        $this->as(ProjectRole::Admin);

        $this->deleteJson($this->url("/{$unused->id}"))->assertNoContent();
        $this->deleteJson($this->url("/{$used->id}"))->assertStatus(409)
            ->assertJsonPath('message', 'This category has expenses. Move or delete them first.');
    }

    public function test_a_category_of_another_project_cannot_be_reached(): void
    {
        $foreign = $this->make('Elsewhere', Project::factory()->create());
        $this->as(ProjectRole::Admin);

        $this->patchJson($this->url("/{$foreign->id}"), ['name' => 'Mine'])->assertNotFound();
        $this->deleteJson($this->url("/{$foreign->id}"))->assertNotFound();
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/expense-categories');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/expense-categories', ['name' => 'X']);
    }
}
