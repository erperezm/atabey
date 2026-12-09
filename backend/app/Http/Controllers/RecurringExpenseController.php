<?php

namespace App\Http\Controllers;

use App\Http\Requests\Expenses\RecurringExpenseRequest;
use App\Models\Project;
use App\Models\RecurringExpense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Monthly expenses such as rent (ATB-5.9). Only the project admin keeps them
 * (`recurring_expenses.manage`); the scheduler turns each into a draft every month, and the drafts
 * are reviewed and confirmed like any other expense.
 */
class RecurringExpenseController extends Controller
{
    /** All of them, by the day of the month they fall on. */
    public function index(Project $project): JsonResponse
    {
        return response()->json(['data' => RecurringExpense::query()->with(['category', 'supplier'])->orderBy('day_of_month')->orderBy('id')->get()
            ->map(fn (RecurringExpense $r): array => $this->present($r))->all()]);
    }

    public function store(RecurringExpenseRequest $request, Project $project): JsonResponse
    {
        $recurring = new RecurringExpense($request->validated());
        $recurring->created_by = $request->user()?->id;
        $recurring->save();

        return response()->json($this->present($recurring->refresh()->load(['category', 'supplier'])), 201);
    }

    public function update(RecurringExpenseRequest $request, Project $project, RecurringExpense $recurringExpense): JsonResponse
    {
        $recurringExpense->update($request->validated());

        return response()->json($this->present($recurringExpense->refresh()->load(['category', 'supplier'])));
    }

    /** Deleting it stops the drafts; the ones already made stay. */
    public function destroy(Project $project, RecurringExpense $recurringExpense): Response
    {
        $recurringExpense->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(RecurringExpense $r): array
    {
        return [
            'id' => $r->id,
            'category' => ['id' => $r->category->id, 'name' => $r->category->name],
            'description' => $r->description,
            'supplier' => $r->supplier === null ? null : ['id' => $r->supplier->id, 'name' => $r->supplier->name],
            'type_606' => $r->type_606,
            'payment_terms' => $r->payment_terms->value,
            'currency' => $r->currency,
            'amount' => $r->amount,
            'day_of_month' => $r->day_of_month,
            'active' => $r->active,
            'last_generated_month' => $r->last_generated_month,
        ];
    }
}
