<?php

namespace App\Expenses;

use App\Models\ExpenseCategory;
use App\Models\Project;
use App\Projects\CurrentProject;

/**
 * The usual expense categories every project starts with (ATB-5.8), in the language of whoever
 * creates the project. They are only a start: the project adds, renames and deletes its own.
 */
final class DefaultExpenseCategories
{
    public function __construct(private readonly CurrentProject $current) {}

    /** Gives the project the usual categories if it has none at all; never touches existing ones. */
    public function ensureFor(Project $project): void
    {
        $this->current->runAs($project, function (): void {
            if (ExpenseCategory::query()->exists()) {
                return;
            }

            /** @var list<string> $names */
            $names = trans('expenses.default_categories');
            foreach ($names as $name) {
                ExpenseCategory::query()->create(['name' => $name]);
            }
        });
    }
}
