<?php

namespace App\Expenses;

use App\Models\Expense;
use App\Models\Project;
use App\Models\RecurringExpense;
use App\Projects\CurrentProject;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates the drafts of the monthly expenses (ATB-5.9). The scheduler runs it every day: from the
 * day of the month a recurring expense falls on, it makes one draft for that month, dated that day.
 * A month never gets two, and a month that was missed is not made up for later. A dollar expense
 * waits, and is tried again the next day, until the rate of the day is set (ATB-2.7).
 */
class RecurringExpenses
{
    public function __construct(private readonly ExpenseWriter $writer, private readonly CurrentProject $current) {}

    /** Makes the drafts that are due; returns how many were created. */
    public function generate(?Carbon $now = null): int
    {
        $now ??= Carbon::now(config('app.timezone'));
        $created = 0;

        foreach (Project::query()->whereNull('archived_at')->get() as $project) {
            $created += $this->current->runAs($project, fn (): int => $this->forProject($now));
        }

        return $created;
    }

    private function forProject(Carbon $now): int
    {
        $month = $now->format('Y-m');
        $created = 0;

        $due = RecurringExpense::query()->where('active', true)->where('day_of_month', '<=', $now->day)
            ->where(fn ($q) => $q->whereNull('last_generated_month')->orWhere('last_generated_month', '<', $month))->get();
        foreach ($due as $recurring) {
            try {
                DB::transaction(function () use ($recurring, $now, $month, &$created): void {
                    // Lock the row so two runs at once cannot both make the draft of the month.
                    $locked = RecurringExpense::query()->whereKey($recurring->id)->lockForUpdate()->firstOrFail();
                    if ($locked->last_generated_month !== null && $locked->last_generated_month >= $month) {
                        return;
                    }
                    $this->draft($locked, $now->copy()->day($locked->day_of_month));
                    $locked->forceFill(['last_generated_month' => $month])->save();
                    $created++;
                });
            } catch (ValidationException|ModelNotFoundException) {
                // No rate for a dollar expense yet, or it was deleted meanwhile: tomorrow, then.
                continue;
            }
        }

        return $created;
    }

    private function draft(RecurringExpense $recurring, Carbon $date): Expense
    {
        $expense = new Expense($this->writer->values([
            'expense_date' => $date->toDateString(),
            'expense_category_id' => $recurring->expense_category_id,
            'description' => $recurring->description,
            'supplier_id' => $recurring->supplier_id,
            'receipt_number' => null,
            'type_606' => $recurring->type_606,
            'payment_terms' => $recurring->payment_terms->value,
            'currency' => $recurring->currency,
            'amount' => $recurring->amount,
        ]));
        $expense->created_by = $recurring->created_by;
        $expense->save();

        return $expense;
    }
}
