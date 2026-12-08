<?php

namespace App\Http\Controllers;

use App\Http\Requests\Payables\PayableDueDateRequest;
use App\Http\Requests\Receivables\AgingRequest;
use App\Http\Requests\Receivables\ReceivableListRequest;
use App\Models\Project;
use App\Models\Sale;
use App\Numbering\DocumentType;
use App\Receivables\ReceivableAging;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * What customers owe the project (ATB-11.1): the credit invoices with their balance and due
 * date. They are created by processing a credit sale, never by hand. Permissions are
 * `receivables.*` (see routes/api.php).
 */
class ReceivableController extends Controller
{
    /** One page of credit invoices, the ones falling due first; `q` looks in the customer's name and tax id. */
    public function index(ReceivableListRequest $request, Project $project): JsonResponse
    {
        $search = $request->string('q')->trim()->toString();
        $today = Carbon::today();

        $query = Sale::query()->where('payment_type', 'credit')->with('customer')
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->whereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('document_number', 'like', $like));
            })
            ->when($request->filled('status'), function ($q) use ($request): void {
                match ($request->input('status')) {
                    'voided' => $q->whereNotNull('voided_at'),
                    'paid' => $q->whereNull('voided_at')->whereColumn('amount_paid', '>=', 'total'),
                    default => $q->whereNull('voided_at')->whereColumn('amount_paid', '<', 'total'),
                };
            })
            ->when($request->boolean('overdue'), fn ($q) => $q->whereNull('voided_at')->whereColumn('amount_paid', '<', 'total')->whereDate('due_date', '<', $today))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->integer('customer_id')))
            ->when($request->filled('due_from'), fn ($q) => $q->whereDate('due_date', '>=', $request->input('due_from')))
            ->when($request->filled('due_to'), fn ($q) => $q->whereDate('due_date', '<=', $request->input('due_to')))
            ->orderBy('due_date')->orderBy('id');

        /** @var LengthAwarePaginator<int, Sale> $page */
        $page = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Sale $s): array => $this->present($s, $today))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /** What customers owe grouped by days overdue, per customer (ATB-11.4). */
    public function aging(AgingRequest $request, Project $project, ReceivableAging $aging): JsonResponse
    {
        $asOf = $request->filled('as_of') ? Carbon::parse($request->string('as_of')->toString()) : Carbon::today();

        return response()->json($aging->on($asOf));
    }

    public function show(Project $project, Sale $sale): JsonResponse
    {
        abort_unless($sale->payment_type === 'credit', 404);

        return response()->json($this->present($sale->load('customer'), Carbon::today()));
    }

    /** Moves the due date, for instance when the customer is given more time. Only while it is owed. */
    public function update(PayableDueDateRequest $request, Project $project, Sale $sale): JsonResponse
    {
        abort_unless($sale->payment_type === 'credit', 404);
        abort_unless($this->status($sale) === 'open', 409, __('receivables.not_open'));

        $sale->update(['due_date' => $request->validated('due_date')]);

        return response()->json($this->present($sale->load('customer'), Carbon::today()));
    }

    private function status(Sale $sale): string
    {
        if ($sale->isVoided()) {
            return 'voided';
        }

        return $sale->balance()->isGreaterThan(0) ? 'open' : 'paid';
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Sale $sale, Carbon $today): array
    {
        $status = $this->status($sale);
        $due = $sale->due_date;
        $overdue = $status === 'open' && $due !== null && $due->lt($today);

        return [
            'id' => $sale->id,
            'invoice' => DocumentType::Invoice->reference($sale->number),
            'customer' => $sale->customer === null ? null : ['id' => $sale->customer->id, 'name' => $sale->customer->name],
            'issued_on' => $sale->sold_on->toDateString(),
            'due_date' => $due?->toDateString(),
            'total' => $sale->total,
            'amount_paid' => $sale->amount_paid,
            'balance' => $status === 'voided' ? '0.00' : (string) $sale->balance(),
            'status' => $status,
            'overdue' => $overdue,
            'days_overdue' => $due !== null && $overdue ? (int) $due->diffInDays($today) : 0,
        ];
    }
}
