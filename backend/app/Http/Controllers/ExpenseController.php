<?php

namespace App\Http\Controllers;

use App\Accounting\PurchasePoster;
use App\Expenses\ExpenseAmounts;
use App\Expenses\ExpenseStatus;
use App\Expenses\PaymentTerms;
use App\Http\Requests\Expenses\ExpenseListRequest;
use App\Http\Requests\Expenses\ExpenseRequest;
use App\Http\Requests\VoidRequest;
use App\Models\Expense;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Money\Currency;
use App\Numbering\DocumentNumbering;
use App\Numbering\DocumentType;
use App\Payables\PayableLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * General expenses of a project (ATB-5.8): rent, electricity, salaries… that do not come from
 * a purchase. An expense starts as a draft; the operator who created it (or an admin) edits and
 * confirms it. Once confirmed it only changes through the admin correction (ATB-9.5) or the
 * void action (ATB-9.1). Permissions are `expenses.*` (see routes/api.php).
 */
class ExpenseController extends Controller
{
    public function __construct(
        private readonly ExpenseAmounts $amounts,
        private readonly DocumentNumbering $numbering,
        private readonly PayableLedger $payables,
        private readonly PurchasePoster $books,
    ) {}

    /** One page of expenses, newest first; `q` looks in description, receipt number and supplier. */
    public function index(ExpenseListRequest $request, Project $project): JsonResponse
    {
        $search = $request->string('q')->trim()->toString();

        $query = Expense::query()
            ->with(['category', 'supplier', 'creator', 'voider'])
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->where(fn ($inner) => $inner->where('description', 'like', $like)
                    ->orWhere('receipt_number', 'like', $like)
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like)));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('expense_category_id', $request->integer('category_id')))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('expense_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('expense_date', '<=', $request->input('to')))
            ->orderByDesc('expense_date')->orderByDesc('id');

        /** @var LengthAwarePaginator<int, Expense> $page */
        $page = $query->paginate($request->integer('per_page', 25));
        $user = $request->user();

        return response()->json([
            'data' => $page->getCollection()->map(fn (Expense $e): array => $this->present($e, $user))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, Project $project, Expense $expense): JsonResponse
    {
        return response()->json($this->present($expense->load(['category', 'supplier', 'creator', 'voider']), $request->user()));
    }

    public function store(ExpenseRequest $request, Project $project): JsonResponse
    {
        $expense = new Expense($this->values($request));
        $expense->created_by = $request->user()?->id;
        $expense->save();

        return response()->json($this->present($this->fresh($expense), $request->user()), 201);
    }

    public function update(ExpenseRequest $request, Project $project, Expense $expense): JsonResponse
    {
        $this->assertEditable($expense, $request->user());

        $expense->update($this->values($request));

        return response()->json($this->present($this->fresh($expense), $request->user()));
    }

    /** Confirms a draft: it gets its number and from now on counts in the books. */
    public function confirm(Request $request, Project $project, Expense $expense): JsonResponse
    {
        $this->assertEditable($expense, $request->user());

        DB::transaction(function () use ($expense, $project, $request): void {
            // Lock the row so two confirmations of the same draft cannot both get a number.
            $locked = Expense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === ExpenseStatus::Draft, 409, __('expenses.already_confirmed'));

            // A dollar expense needs today's rate, and takes it, at the moment it is confirmed.
            $amounts = $this->amounts->for(Currency::from($locked->currency), $locked->amount);
            $locked->forceFill($amounts + [
                'status' => ExpenseStatus::Confirmed,
                'number' => $this->numbering->next($project, DocumentType::Expense),
                'confirmed_at' => Carbon::now(),
            ])->save();
            // On credit it is owed to the supplier until it is paid (ATB-10.1).
            $this->payables->sync($locked);
            $this->books->postExpense($locked->refresh(), $request->user()?->id);
        });

        return response()->json($this->present($this->fresh($expense), $request->user()));
    }

    /**
     * Voids a confirmed expense with a reason (ATB-9.1). It stays on record but stops counting.
     * Voiding it twice, or at the same moment as someone else, changes nothing the second time.
     */
    public function void(VoidRequest $request, Project $project, Expense $expense): JsonResponse
    {
        $userId = $request->user()?->id;
        $reason = $request->string('reason')->toString();

        DB::transaction(function () use ($expense, $userId, $reason): void {
            $locked = Expense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === ExpenseStatus::Confirmed, 409, __('expenses.void_only_confirmed'));

            $locked->forceFill(['status' => ExpenseStatus::Voided])->save();
            $locked->markVoided($userId, $reason);
            $this->payables->void($locked);
            $this->books->voidExpense($locked, $userId);
        });

        return response()->json($this->present($this->fresh($expense), $request->user()));
    }

    /** A draft, or an expense voided and then reviewed (ATB-9.2), is deleted; a confirmed one is voided first. */
    public function destroy(Project $project, Expense $expense): Response|JsonResponse
    {
        if (! in_array($expense->status, [ExpenseStatus::Draft, ExpenseStatus::Voided], true)) {
            return response()->json(['message' => __('expenses.not_draft')], 409);
        }

        DB::transaction(function () use ($expense): void {
            $this->payables->forget($expense);
            $expense->delete();
        });

        return response()->noContent();
    }

    /** Only a draft changes, and an operator changes only their own; an admin changes any. */
    private function assertEditable(Expense $expense, ?User $user): void
    {
        abort_unless($expense->status === ExpenseStatus::Draft, 409, __('expenses.not_draft'));
        abort_unless($this->mayEdit($expense, $user), 403, __('expenses.not_yours'));
    }

    private function mayEdit(Expense $expense, ?User $user): bool
    {
        return $user !== null && ($expense->created_by === $user->id || $user->can('expenses.correct'));
    }

    /**
     * What is saved: the typed data plus what depends on it (rate, pesos, due date).
     *
     * @return array<string, mixed>
     */
    private function values(ExpenseRequest $request): array
    {
        $data = $request->validated();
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

    private function fresh(Expense $expense): Expense
    {
        return $expense->refresh()->load(['category', 'supplier', 'creator', 'voider']);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Expense $expense, ?User $user): array
    {
        return [
            'id' => $expense->id,
            'number' => $expense->reference(),
            'status' => $expense->status->value,
            'expense_date' => $expense->expense_date->toDateString(),
            'category' => ['id' => $expense->category->id, 'name' => $expense->category->name],
            'description' => $expense->description,
            'supplier' => $expense->supplier === null ? null : ['id' => $expense->supplier->id, 'name' => $expense->supplier->name],
            'receipt_number' => $expense->receipt_number,
            'type_606' => $expense->type_606,
            'payment_terms' => $expense->payment_terms->value,
            'due_date' => $expense->due_date?->toDateString(),
            'currency' => $expense->currency,
            'exchange_rate' => $expense->exchange_rate,
            'amount' => $expense->amount,
            'amount_dop' => $expense->amount_dop,
            'created_by' => $expense->creator === null ? null : ['id' => $expense->creator->id, 'name' => $expense->creator->name],
            'confirmed_at' => $expense->confirmed_at?->toIso8601String(),
            'voided' => $expense->voidSummary(),
            // Whether the person asking may change and confirm it, so the screen can offer it.
            'editable' => $expense->status === ExpenseStatus::Draft && $this->mayEdit($expense, $user),
        ];
    }
}
