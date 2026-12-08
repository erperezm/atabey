<?php

namespace App\Purchasing;

use App\Accounting\PurchasePoster;
use App\Expenses\ExpenseAmounts;
use App\Expenses\PaymentTerms;
use App\Models\Batch;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\PurchaseExpense;
use App\Models\PurchaseLine;
use App\Models\Supplier;
use App\Money\Currency;
use App\Money\DailyRates;
use App\Money\Money;
use App\Money\Scale;
use App\Numbering\DocumentNumbering;
use App\Numbering\DocumentType;
use App\Payables\PayableLedger;
use App\Stock\StockLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * Writes a purchase: its header, lines and expenses, and receives its lines into stock. It is
 * shared by the purchases API and the spreadsheet import (ATB-5.10), so both save and receive
 * a purchase the same way. It validates nothing: callers hand it validated data. The caller
 * opens the transaction.
 */
class PurchaseWriter
{
    public function __construct(
        private readonly DailyRates $rates,
        private readonly ExpenseAmounts $amounts,
        private readonly PurchaseCosting $costing,
        private readonly PriceSuggester $prices,
        private readonly StockLedger $ledger,
        private readonly DocumentNumbering $numbering,
        private readonly PayableLedger $payables,
        private readonly PurchasePoster $books,
    ) {}

    /**
     * Confirms a locked draft (ATB-5.5): receives its goods, gives it its number, records what is
     * owed when it is on credit (ATB-10.1) and posts its entries (ATB-16.3).
     */
    public function confirm(Purchase $locked, Project $project, ?int $userId): void
    {
        $this->receive($locked, $project, $userId);

        $locked->forceFill([
            'status' => PurchaseStatus::Confirmed,
            'number' => $this->numbering->next($project, DocumentType::Purchase),
            'confirmed_at' => Carbon::now(),
        ])->save();
        $this->payables->sync($locked->refresh());
        $this->books->post($locked, $userId);
    }

    /**
     * Receives the lines of a purchase into stock (ATB-5.5): each becomes a batch in its location
     * at its final cost of one base unit in pesos, and the price and margin the project would
     * suggest are kept on the line. Used to confirm a draft and to correct a confirmed purchase.
     */
    public function receive(Purchase $locked, Project $project, ?int $userId): void
    {
        $locked->load(['lines.product', 'lines.packaging', 'lines.location.warehouse', 'expenses']);

        foreach ($locked->lines as $line) {
            abort_unless(BigDecimal::of($line->quantity)->isPositive(), 422, __('purchases.line_without_quantity'));
            // A draft may lack the expiry while goods are still being received; the batch cannot.
            abort_if($line->product->tracks_expiry && $line->expiry_date === null, 422, __('purchases.expiry_required'));
            abort_unless($line->product->active, 422, __('purchases.product_inactive'));
            abort_unless($line->location->active && $line->location->warehouse->active, 422, __('purchases.location_inactive'));
        }

        $costs = [];
        foreach ($this->costing->for($locked) as $row) {
            $costs[$row['line_id']] = $row;
        }
        foreach ($locked->lines as $line) {
            $cost = $costs[$line->id];
            $percent = $line->product->profit_percent ?? $project->profit_percent;
            $suggestion = $this->prices->suggest($cost['final_unit_cost'], $percent, $project->profit_method);

            $batch = new Batch([
                'product_id' => $line->product_id, 'batch_number' => $line->batch_number,
                'expiry_date' => $line->expiry_date, 'unit_cost' => $cost['final_unit_cost'],
            ]);
            $batch->save();
            $this->ledger->receive($batch, $line->location, $cost['base_quantity'], $locked, $userId, null);

            $line->update([
                'batch_id' => $batch->id, 'final_unit_cost' => $cost['final_unit_cost'],
                'suggested_price' => $suggestion['price'], 'expected_margin' => $suggestion['margin'],
            ]);
        }
    }

    /**
     * The header as saved: the typed data plus what depends on it (rate, due date).
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function header(array $validated, Project $project, ?Purchase $purchase = null, bool $keepRate = false): array
    {
        $data = Arr::except($validated, ['lines', 'expenses', 'exchange_rate']);
        $currency = Currency::from($data['currency']);
        $supplier = Supplier::query()->findOrFail($data['supplier_id']);

        $data['proration_method'] ??= $project->proration_method->value;

        return $data + $this->rate($validated['exchange_rate'] ?? null, $currency, $purchase, $keepRate) + [
            // What is owed falls due the supplier's credit days after the purchase date.
            'due_date' => $data['payment_terms'] === PaymentTerms::Credit->value
                ? Carbon::parse($data['purchase_date'])->addDays($supplier->credit_days)->toDateString()
                : null,
        ];
    }

    /**
     * The rate the document is saved with (ATB-5.2): pesos are 1; an admin's own rate for this
     * document wins and is kept on later edits; otherwise the rate of the day, and without one
     * nothing in dollars is saved (ATB-2.7).
     *
     * @return array{exchange_rate: string, rate_overridden: bool}
     */
    private function rate(mixed $typedRate, Currency $currency, ?Purchase $purchase, bool $keepRate = false): array
    {
        if ($currency === Currency::DOP) {
            return ['exchange_rate' => '1.000000', 'rate_overridden' => false];
        }
        if ($typedRate !== null && $typedRate !== '') {
            return ['exchange_rate' => (string) BigDecimal::of((string) $typedRate)->toScale(Scale::RATE, RoundingMode::HalfUp), 'rate_overridden' => true];
        }
        if ($purchase !== null && ($purchase->rate_overridden || $keepRate) && $purchase->currency === $currency->value) {
            // A corrected purchase keeps the rate it was made at, so the correction needs no rate of the day.
            return ['exchange_rate' => $purchase->exchange_rate, 'rate_overridden' => $purchase->rate_overridden];
        }

        return ['exchange_rate' => $this->rates->requireToday()->value(), 'rate_overridden' => false];
    }

    /**
     * Makes the purchase's lines the ones sent: those with an `id` are updated, the rest created,
     * and any line not sent is removed.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public function saveLines(Purchase $purchase, array $lines): void
    {
        $existing = $purchase->lines()->get()->keyBy('id');
        $kept = [];

        // The validator may hand the lines back out of order (those with an id first); typed order rules.
        ksort($lines);
        foreach (array_values($lines) as $position => $data) {
            $values = [
                'position' => $position + 1,
                'product_id' => $data['product_id'],
                'packaging_id' => $data['packaging_id'] ?? null,
                'quantity' => $data['quantity'],
                'expected_quantity' => $data['expected_quantity'] ?? null,
                'unit_cost' => $data['unit_cost'],
                'batch_number' => $data['batch_number'] ?? null,
                'expiry_date' => $data['expiry_date'] ?? null,
                'location_id' => $data['location_id'],
                'proration_percent' => $data['proration_percent'] ?? null,
            ];
            $line = ! empty($data['id']) ? $existing->get($data['id']) : null;
            if ($line === null) {
                $line = new PurchaseLine($values);
                $line->purchase_id = $purchase->id;
                $line->save();
            } else {
                $line->update($values);
            }
            $kept[] = $line->id;
        }

        $existing->except($kept)->each(fn (PurchaseLine $line) => $line->delete());
    }

    /**
     * Makes the purchase's expenses the ones sent, like the lines. Each takes today's rate when it
     * is in dollars, and keeps its own rate on later edits while its currency does not change.
     *
     * @param  list<array<string, mixed>>  $expenses
     */
    public function saveExpenses(Purchase $purchase, array $expenses): void
    {
        $existing = $purchase->expenses()->get()->keyBy('id');
        $kept = [];

        ksort($expenses);
        foreach (array_values($expenses) as $position => $data) {
            $currency = Currency::from($data['currency']);
            $expense = ! empty($data['id']) ? $existing->get($data['id']) : null;
            $amounts = $this->amounts->for($currency, (string) $data['amount']);
            if ($expense !== null && $expense->currency === $currency->value && $currency !== Currency::DOP) {
                // Same dollars, same rate as before: editing a draft does not move its cost.
                $amounts = $this->amountsAt($expense->exchange_rate, $currency, (string) $data['amount']);
            }
            $values = [
                'position' => $position + 1,
                'expense_category_id' => $data['expense_category_id'],
                'description' => $data['description'],
                'supplier_id' => $data['supplier_id'] ?? null,
                'currency' => $currency->value,
                'amount' => $data['amount'],
            ] + $amounts;
            if ($expense === null) {
                $expense = new PurchaseExpense($values);
                $expense->purchase_id = $purchase->id;
                $expense->save();
            } else {
                $expense->update($values);
            }
            $kept[] = $expense->id;
        }

        $existing->except($kept)->each(fn (PurchaseExpense $expense) => $expense->delete());
    }

    /**
     * An amount in pesos at a rate already stored.
     *
     * @return array{exchange_rate: string, amount_dop: string}
     */
    private function amountsAt(string $rate, Currency $currency, string $amount): array
    {
        $pesos = Money::of($amount, $currency)->times($rate)->rounded(Scale::TOTAL);

        return ['exchange_rate' => $rate, 'amount_dop' => $pesos->amount(Scale::TOTAL)];
    }
}
