<?php

namespace App\Expenses;

use App\Accounting\PurchasePoster;
use App\Models\Expense;
use App\Models\Project;
use App\Models\Supplier;
use App\Money\Currency;
use App\Numbering\DocumentNumbering;
use App\Numbering\DocumentType;
use App\Payables\PayableLedger;
use Illuminate\Support\Carbon;

/**
 * Writes the general expenses (ATB-5.8): what is saved from the typed data, and the confirmation.
 * Shared by the expenses API and the spreadsheet import (ATB-5.10). It validates nothing and opens
 * no transaction: callers hand it validated data and wrap it themselves.
 */
class ExpenseWriter
{
    public function __construct(
        private readonly ExpenseAmounts $amounts,
        private readonly DocumentNumbering $numbering,
        private readonly PayableLedger $payables,
        private readonly PurchasePoster $books,
    ) {}

    /**
     * What is saved: the typed data plus what depends on it (rate, pesos, due date).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function values(array $data): array
    {
        $currency = Currency::from($data['currency']);
        $credit = $data['payment_terms'] === PaymentTerms::Credit->value;
        $supplier = $credit ? Supplier::query()->find($data['supplier_id']) : null;

        return $data + $this->amounts->for($currency, (string) $data['amount']) + [
            // What is owed falls due the supplier's credit days after the expense date.
            'due_date' => $supplier === null
                ? null
                : Carbon::parse($data['expense_date'])->addDays($supplier->credit_days)->toDateString(),
        ];
    }

    /** Confirms a locked draft: it gets its number, what is owed is recorded and its entries are posted. */
    public function confirm(Expense $locked, Project $project, ?int $userId): void
    {
        // A dollar expense needs today's rate, and takes it, at the moment it is confirmed.
        $amounts = $this->amounts->for(Currency::from($locked->currency), $locked->amount);
        $locked->forceFill($amounts + [
            'status' => ExpenseStatus::Confirmed,
            'number' => $this->numbering->next($project, DocumentType::Expense),
            'confirmed_at' => Carbon::now(),
        ])->save();
        // On credit it is owed to the supplier until it is paid (ATB-10.1).
        $this->payables->sync($locked);
        $this->books->postExpense($locked->refresh(), $userId);
    }
}
