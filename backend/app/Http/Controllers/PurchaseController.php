<?php

namespace App\Http\Controllers;

use App\Accounting\PurchasePoster;
use App\Expenses\ExpenseAmounts;
use App\Expenses\PaymentTerms;
use App\Http\Requests\Purchasing\PurchaseCorrectionRequest;
use App\Http\Requests\Purchasing\PurchaseListRequest;
use App\Http\Requests\Purchasing\PurchaseRequest;
use App\Http\Requests\VoidRequest;
use App\Models\Batch;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\PurchaseExpense;
use App\Models\PurchaseLine;
use App\Models\Supplier;
use App\Models\User;
use App\Money\Currency;
use App\Money\DailyRates;
use App\Money\Money;
use App\Money\Scale;
use App\Numbering\DocumentNumbering;
use App\Numbering\DocumentType;
use App\Payables\PayableLedger;
use App\Purchasing\PriceSuggester;
use App\Purchasing\PurchaseCosting;
use App\Purchasing\PurchaseStatus;
use App\Purchasing\PurchaseVoider;
use App\Stock\StockLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Purchases of a project (ATB-5.1): what arrived from a supplier, with several lines. A purchase
 * starts as a draft that does not touch inventory; the operator who created it (or an admin)
 * edits it. Confirming it (ATB-5.5) and voiding it (ATB-9.1) come later. Permissions are
 * `purchases.*` (see routes/api.php).
 */
class PurchaseController extends Controller
{
    public function __construct(
        private readonly DailyRates $rates,
        private readonly ExpenseAmounts $amounts,
        private readonly PurchaseCosting $costing,
        private readonly PriceSuggester $prices,
        private readonly StockLedger $ledger,
        private readonly DocumentNumbering $numbering,
        private readonly PurchaseVoider $voider,
        private readonly PayableLedger $payables,
        private readonly PurchasePoster $books,
    ) {}

    /** One page of purchases, newest first; `q` looks in the supplier's name and its invoice number. */
    public function index(PurchaseListRequest $request, Project $project): JsonResponse
    {
        $search = $request->string('q')->trim()->toString();

        $query = Purchase::query()
            ->with(['supplier', 'creator', 'voider', 'corrector', 'lines', 'expenses'])
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->where(fn ($inner) => $inner->where('supplier_invoice', 'like', $like)
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like)));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('purchase_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('purchase_date', '<=', $request->input('to')))
            ->orderByDesc('purchase_date')->orderByDesc('id');

        /** @var LengthAwarePaginator<int, Purchase> $page */
        $page = $query->paginate($request->integer('per_page', 25));
        $user = $request->user();

        return response()->json([
            // The list shows totals only; the lines come with one purchase.
            'data' => $page->getCollection()->map(fn (Purchase $p): array => $this->present($p, $user, withLines: false))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, Project $project, Purchase $purchase): JsonResponse
    {
        return response()->json($this->present($this->fresh($purchase), $request->user()));
    }

    public function store(PurchaseRequest $request, Project $project): JsonResponse
    {
        $purchase = DB::transaction(function () use ($request, $project): Purchase {
            $purchase = new Purchase($this->header($request, $project));
            $purchase->created_by = $request->user()?->id;
            $purchase->save();
            $this->saveLines($purchase, $request->validated('lines'));
            $this->saveExpenses($purchase, $request->validated('expenses') ?? []);

            return $purchase;
        });

        return response()->json($this->present($this->fresh($purchase), $request->user()), 201);
    }

    public function update(PurchaseRequest $request, Project $project, Purchase $purchase): JsonResponse
    {
        $this->assertEditable($purchase, $request->user());

        DB::transaction(function () use ($request, $project, $purchase): void {
            $purchase->update($this->header($request, $project, $purchase));
            $this->saveLines($purchase, $request->validated('lines'));
            $this->saveExpenses($purchase, $request->validated('expenses') ?? []);
        });

        return response()->json($this->present($this->fresh($purchase), $request->user()));
    }

    /**
     * Confirms a draft (ATB-5.5): it gets its number, each line becomes a batch in its location
     * at the final cost of one base unit in pesos (expenses included), and the price and margin
     * the project would suggest are kept on the line. From then on an operator cannot change it;
     * voiding (ATB-9.1) and correcting (ATB-9.5) come later.
     */
    public function confirm(Request $request, Project $project, Purchase $purchase): JsonResponse
    {
        $this->assertEditable($purchase, $request->user());

        DB::transaction(function () use ($request, $project, $purchase): void {
            // Lock the row so two confirmations of the same draft cannot both receive the goods.
            $locked = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === PurchaseStatus::Draft, 409, __('purchases.already_confirmed'));

            $this->receive($locked, $project, $request->user()?->id);

            $locked->forceFill([
                'status' => PurchaseStatus::Confirmed,
                'number' => $this->numbering->next($project, DocumentType::Purchase),
                'confirmed_at' => Carbon::now(),
            ])->save();
            // On credit it is owed to the supplier until it is paid (ATB-10.1).
            $this->payables->sync($locked->refresh());
            $this->books->post($locked, $request->user()?->id);
        });

        return response()->json($this->present($this->fresh($purchase), $request->user()));
    }

    /**
     * Corrects a confirmed purchase as an admin (ATB-9.5): what it received leaves the stock, the
     * header, lines and expenses are replaced by the corrected ones and the goods are received
     * again at the new costs. The number and the date it was confirmed stay, and so does the rate
     * of the document unless the admin sets another. Only possible while the goods are untouched,
     * like voiding; otherwise the sale or movement that used them is voided first.
     */
    public function correct(PurchaseCorrectionRequest $request, Project $project, Purchase $purchase): JsonResponse
    {
        $userId = $request->user()?->id;
        $reason = $request->string('reason')->toString();

        DB::transaction(function () use ($request, $project, $purchase, $userId, $reason): void {
            $locked = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === PurchaseStatus::Confirmed, 409, __('purchases.correct_only_confirmed'));

            $this->voider->takeGoodsOut($locked, $userId, $reason);
            $locked->update($this->header($request, $project, $locked, keepRate: true));
            $this->saveLines($locked, $request->validated('lines'));
            $this->saveExpenses($locked, $request->validated('expenses') ?? []);
            $this->receive($locked->refresh(), $project, $userId);
            $this->payables->sync($locked->refresh());
            $this->books->post($locked, $userId);
            $locked->markCorrected($userId, $reason);
        });

        return response()->json($this->present($this->fresh($purchase), $request->user()));
    }

    /**
     * Voids a confirmed purchase with a reason (ATB-9.1). The goods it received leave the stock;
     * that is only possible while none of them was sold or moved.
     */
    public function void(VoidRequest $request, Project $project, Purchase $purchase): JsonResponse
    {
        $this->voider->void($purchase, $request->user()?->id, $request->string('reason')->toString());

        return response()->json($this->present($this->fresh($purchase), $request->user()));
    }

    /**
     * Receives the lines of a purchase into stock (ATB-5.5): each becomes a batch in its location
     * at its final cost of one base unit in pesos, and the price and margin the project would
     * suggest are kept on the line. Used to confirm a draft and to correct a confirmed purchase.
     */
    private function receive(Purchase $locked, Project $project, ?int $userId): void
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
     * A draft is deleted by anyone who may delete; a voided purchase is deleted after review
     * (ATB-9.2). A confirmed one stands: it is voided first. Its batches and stock movements stay,
     * since they are the history of the stock.
     */
    public function destroy(Request $request, Project $project, Purchase $purchase): Response
    {
        if ($purchase->status !== PurchaseStatus::Voided) {
            $this->assertEditable($purchase, $request->user());
        }

        DB::transaction(function () use ($purchase): void {
            $this->payables->forget($purchase);
            $purchase->lines()->each(fn (PurchaseLine $line) => $line->delete());
            $purchase->expenses()->each(fn (PurchaseExpense $expense) => $expense->delete());
            $purchase->delete();
        });

        return response()->noContent();
    }

    /** Only a draft changes, and an operator changes only their own; an admin changes any. */
    private function assertEditable(Purchase $purchase, ?User $user): void
    {
        abort_unless($purchase->status === PurchaseStatus::Draft, 409, __('purchases.not_draft'));
        abort_unless($this->mayEdit($purchase, $user), 403, __('purchases.not_yours'));
    }

    private function mayEdit(Purchase $purchase, ?User $user): bool
    {
        return $user !== null && ($purchase->created_by === $user->id || $user->can('purchases.correct'));
    }

    /**
     * The header as saved: the typed data plus what depends on it (rate, due date).
     *
     * @return array<string, mixed>
     */
    private function header(PurchaseRequest $request, Project $project, ?Purchase $purchase = null, bool $keepRate = false): array
    {
        $data = $request->safe()->except(['lines', 'expenses', 'exchange_rate']);
        $currency = Currency::from($data['currency']);
        $supplier = Supplier::query()->findOrFail($data['supplier_id']);

        $data['proration_method'] ??= $project->proration_method->value;

        return $data + $this->rate($request, $currency, $purchase, $keepRate) + [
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
    private function rate(PurchaseRequest $request, Currency $currency, ?Purchase $purchase, bool $keepRate = false): array
    {
        if ($currency === Currency::DOP) {
            return ['exchange_rate' => '1.000000', 'rate_overridden' => false];
        }
        if ($request->filled('exchange_rate')) {
            return ['exchange_rate' => (string) BigDecimal::of((string) $request->input('exchange_rate'))->toScale(Scale::RATE, RoundingMode::HalfUp), 'rate_overridden' => true];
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
    private function saveLines(Purchase $purchase, array $lines): void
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
    private function saveExpenses(Purchase $purchase, array $expenses): void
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

    private function fresh(Purchase $purchase): Purchase
    {
        return $purchase->refresh()->load(['supplier', 'creator', 'voider', 'corrector', 'lines.product.unit', 'lines.packaging', 'lines.location.warehouse', 'expenses.category', 'expenses.supplier']);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Purchase $purchase, ?User $user, bool $withLines = true): array
    {
        $currency = Currency::from($purchase->currency);
        $total = Money::zero($currency);
        foreach ($purchase->lines as $line) {
            $total = $total->plus($this->lineTotal($line, $currency));
        }

        $data = [
            'id' => $purchase->id,
            'number' => $purchase->reference(),
            'status' => $purchase->status->value,
            'purchase_date' => $purchase->purchase_date->toDateString(),
            'supplier' => ['id' => $purchase->supplier->id, 'name' => $purchase->supplier->name],
            'supplier_invoice' => $purchase->supplier_invoice,
            'kind' => $purchase->kind->value,
            'payment_terms' => $purchase->payment_terms->value,
            'due_date' => $purchase->due_date?->toDateString(),
            'origin' => $purchase->origin,
            'currency' => $purchase->currency,
            'exchange_rate' => $purchase->exchange_rate,
            'rate_overridden' => $purchase->rate_overridden,
            'proration_method' => $purchase->proration_method->value,
            'line_count' => $purchase->lines->count(),
            'expenses_total_dop' => $this->expensesTotal($purchase),
            'total' => $total->amount(Scale::TOTAL),
            'total_dop' => $this->inPesos($total, $purchase)->amount(Scale::TOTAL),
            'created_by' => $purchase->creator === null ? null : ['id' => $purchase->creator->id, 'name' => $purchase->creator->name],
            'confirmed_at' => $purchase->confirmed_at?->toIso8601String(),
            'voided' => $purchase->voidSummary(),
            'corrected' => $purchase->correctionSummary(),
            // Whether the person asking may change it, so the screen can offer it.
            'editable' => $purchase->status === PurchaseStatus::Draft && $this->mayEdit($purchase, $user),
        ];

        if ($withLines) {
            $data['lines'] = $purchase->lines->map(fn (PurchaseLine $line): array => [
                'id' => $line->id,
                'product' => ['id' => $line->product->id, 'code' => $line->product->code, 'name' => $line->product->name, 'unit' => $line->product->unit->name],
                'packaging' => $line->packaging === null ? null : ['id' => $line->packaging->id, 'name' => $line->packaging->name, 'factor' => $line->packaging->factor],
                'quantity' => $line->quantity,
                'expected_quantity' => $line->expected_quantity,
                'unit_cost' => $line->unit_cost,
                'line_total' => $this->lineTotal($line, $currency)->amount(Scale::TOTAL),
                'line_total_dop' => $this->inPesos($this->lineTotal($line, $currency), $purchase)->amount(Scale::TOTAL),
                'batch_number' => $line->batch_number,
                'expiry_date' => $line->expiry_date?->toDateString(),
                'location' => ['id' => $line->location->id, 'name' => $line->location->name],
                'warehouse' => ['id' => $line->location->warehouse->id, 'name' => $line->location->warehouse->name],
            ])->values()->all();
        }

        if ($withLines) {
            // What each line really cost once the expenses are shared (ATB-5.4).
            $costing = [];
            foreach ($this->costing->for($purchase) as $row) {
                $costing[$row['line_id']] = $row;
            }
            foreach ($data['lines'] as $i => $line) {
                $row = $costing[$line['id']];
                $data['lines'][$i] += [
                    'proration_percent' => $purchase->lines[$i]->proration_percent,
                    'suggested_price' => $purchase->lines[$i]->suggested_price,
                    'expected_margin' => $purchase->lines[$i]->expected_margin,
                    'batch_id' => $purchase->lines[$i]->batch_id,
                    'base_quantity' => $row['base_quantity'],
                    'share' => $row['share'],
                    'allocated_dop' => $row['allocated'],
                    'original_unit_cost_dop' => $row['original_unit_cost'],
                    'final_unit_cost_dop' => $row['final_unit_cost'],
                ];
            }
            $data['expenses'] = $purchase->expenses->map(fn (PurchaseExpense $e): array => [
                'id' => $e->id,
                'category' => ['id' => $e->category->id, 'name' => $e->category->name],
                'description' => $e->description,
                'supplier' => $e->supplier === null ? null : ['id' => $e->supplier->id, 'name' => $e->supplier->name],
                'currency' => $e->currency,
                'exchange_rate' => $e->exchange_rate,
                'amount' => $e->amount,
                'amount_dop' => $e->amount_dop,
            ])->values()->all();
        }

        return $data;
    }

    /** What the purchase's expenses add up to, in pesos. */
    private function expensesTotal(Purchase $purchase): string
    {
        $total = Money::zero(Currency::DOP);
        foreach ($purchase->expenses as $expense) {
            $total = $total->plus(Money::of($expense->amount_dop, Currency::DOP));
        }

        return $total->amount(Scale::TOTAL);
    }

    /** An amount of the purchase in pesos, at the rate the document stores. */
    private function inPesos(Money $amount, Purchase $purchase): Money
    {
        return $amount->currency === Currency::DOP
            ? $amount
            : Money::of($amount->times($purchase->exchange_rate)->rounded(Scale::TOTAL)->amount(Scale::TOTAL), Currency::DOP);
    }

    private function lineTotal(PurchaseLine $line, Currency $currency): Money
    {
        return Money::of($line->unit_cost, $currency)->times($line->quantity)->rounded(Scale::TOTAL);
    }
}
