<?php

namespace App\Http\Controllers;

use App\Accounting\PurchasePoster;
use App\Http\Requests\Purchasing\PurchaseCorrectionRequest;
use App\Http\Requests\Purchasing\PurchaseListRequest;
use App\Http\Requests\Purchasing\PurchaseRequest;
use App\Http\Requests\VoidRequest;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\PurchaseExpense;
use App\Models\PurchaseLine;
use App\Models\User;
use App\Money\Currency;
use App\Money\Money;
use App\Money\Scale;
use App\Numbering\DocumentNumbering;
use App\Numbering\DocumentType;
use App\Payables\PayableLedger;
use App\Purchasing\PurchaseCosting;
use App\Purchasing\PurchaseStatus;
use App\Purchasing\PurchaseVoider;
use App\Purchasing\PurchaseWriter;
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
        private readonly PurchaseCosting $costing,
        private readonly PurchaseWriter $writer,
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
            $purchase = new Purchase($this->writer->header($request->validated(), $project));
            $purchase->created_by = $request->user()?->id;
            $purchase->save();
            $this->writer->saveLines($purchase, $request->validated('lines'));
            $this->writer->saveExpenses($purchase, $request->validated('expenses') ?? []);

            return $purchase;
        });

        return response()->json($this->present($this->fresh($purchase), $request->user()), 201);
    }

    public function update(PurchaseRequest $request, Project $project, Purchase $purchase): JsonResponse
    {
        $this->assertEditable($purchase, $request->user());

        DB::transaction(function () use ($request, $project, $purchase): void {
            $purchase->update($this->writer->header($request->validated(), $project, $purchase));
            $this->writer->saveLines($purchase, $request->validated('lines'));
            $this->writer->saveExpenses($purchase, $request->validated('expenses') ?? []);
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

            $this->writer->receive($locked, $project, $request->user()?->id);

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
            $locked->update($this->writer->header($request->validated(), $project, $locked, keepRate: true));
            $this->writer->saveLines($locked, $request->validated('lines'));
            $this->writer->saveExpenses($locked, $request->validated('expenses') ?? []);
            $this->writer->receive($locked->refresh(), $project, $userId);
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
