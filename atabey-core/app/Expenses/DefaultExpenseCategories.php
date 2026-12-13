<?php

namespace App\Expenses;

use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\Project;
use App\Projects\CurrentProject;

/**
 * The usual expense categories every project starts with (ATB-5.8), in the language of whoever
 * creates the project, each posting to its own account of the chart (ATB-16.2). They are only a start:
 * the project adds, renames and deletes its own.
 */
final class DefaultExpenseCategories
{
    /** The account of the standard chart of each usual category, in the order of `expenses.default_categories`. */
    public const ACCOUNT_CODES = ['6101', '6102', '6103', '6104', '6105', '6107', '6113'];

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
            foreach ($names as $i => $name) {
                ExpenseCategory::query()->create([
                    'name' => $name,
                    'account_id' => Account::query()->where('code', self::ACCOUNT_CODES[$i])->value('id'),
                ]);
            }
        });
    }
}
