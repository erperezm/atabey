<?php

namespace App\Http\Controllers;

use App\Http\Requests\Expenses\ExpenseCategoryRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Project;
use App\Models\PurchaseExpense;
use App\Models\RecurringExpense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Expense categories of a project (ATB-5.8). Every member reads them; operators create and
 * rename; only the project admin deletes (permissions `expense_categories.*`).
 */
class ExpenseCategoryController extends Controller
{
    /** All categories, in alphabetical order. */
    public function index(Project $project): JsonResponse
    {
        return response()->json(
            ExpenseCategory::query()->orderBy('name')->get()->map(fn (ExpenseCategory $c): array => $this->present($c))->all(),
        );
    }

    public function store(ExpenseCategoryRequest $request, Project $project): JsonResponse
    {
        $category = ExpenseCategory::query()->create($request->validated());

        return response()->json($this->present($category), 201);
    }

    public function update(ExpenseCategoryRequest $request, Project $project, ExpenseCategory $expenseCategory): JsonResponse
    {
        $expenseCategory->update($request->validated());

        return response()->json($this->present($expenseCategory));
    }

    /** A category with expenses is kept, so no expense ever loses its category. */
    public function destroy(Project $project, ExpenseCategory $expenseCategory): Response|JsonResponse
    {
        if (Expense::query()->where('expense_category_id', $expenseCategory->id)->exists()
            || PurchaseExpense::query()->where('expense_category_id', $expenseCategory->id)->exists()
            || RecurringExpense::query()->where('expense_category_id', $expenseCategory->id)->exists()) {
            return response()->json(['message' => __('expenses.category_in_use')], 409);
        }

        $expenseCategory->delete();

        return response()->noContent();
    }

    /**
     * @return array{id: int, name: string, account_id: int|null}
     */
    private function present(ExpenseCategory $category): array
    {
        return ['id' => $category->id, 'name' => $category->name, 'account_id' => $category->account_id];
    }
}
