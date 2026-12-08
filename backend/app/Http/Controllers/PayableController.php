<?php

namespace App\Http\Controllers;

use App\Http\Requests\Payables\AgingRequest;
use App\Http\Requests\Payables\PayableDueDateRequest;
use App\Http\Requests\Payables\PayableListRequest;
use App\Models\Payable;
use App\Models\Project;
use App\Payables\PayableAging;
use App\Payables\PayableStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * What the project owes its suppliers (ATB-10.1). Payables are created by confirming a credit
 * purchase or expense, never by hand; here they are listed and their due date adjusted.
 * Permissions are `payables.*` (see routes/api.php).
 */
class PayableController extends Controller
{
    /** One page of payables, the ones falling due first; `q` looks in the supplier's name and the invoice number. */
    public function index(PayableListRequest $request, Project $project): JsonResponse
    {
        $search = $request->string('q')->trim()->toString();
        $today = Carbon::today();

        $query = Payable::query()
            ->with(['supplier', 'source'])
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->whereHas('supplier', fn ($s) => $s->where('name', 'like', $like)->orWhere('document_number', 'like', $like));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->boolean('overdue'), fn ($q) => $q->where('status', PayableStatus::Open->value)->whereDate('due_date', '<', $today))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
            ->when($request->filled('due_from'), fn ($q) => $q->whereDate('due_date', '>=', $request->input('due_from')))
            ->when($request->filled('due_to'), fn ($q) => $q->whereDate('due_date', '<=', $request->input('due_to')))
            ->orderBy('due_date')->orderBy('id');

        /** @var LengthAwarePaginator<int, Payable> $page */
        $page = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Payable $p): array => $this->present($p, $today))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /** What is owed grouped by days overdue, per supplier and currency (ATB-10.4). */
    public function aging(AgingRequest $request, Project $project, PayableAging $aging): JsonResponse
    {
        $asOf = $request->filled('as_of') ? Carbon::parse($request->string('as_of')->toString()) : Carbon::today();

        return response()->json($aging->on($asOf));
    }

    public function show(Project $project, Payable $payable): JsonResponse
    {
        return response()->json($this->present($payable->load(['supplier', 'source']), Carbon::today()));
    }

    /** Moves the due date, for instance when the supplier grants more time. Only while it is owed. */
    public function update(PayableDueDateRequest $request, Project $project, Payable $payable): JsonResponse
    {
        abort_unless($payable->status === PayableStatus::Open, 409, __('payables.not_open'));

        $payable->update(['due_date' => $request->validated('due_date')]);

        return response()->json($this->present($payable->load(['supplier', 'source']), Carbon::today()));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Payable $payable, Carbon $today): array
    {
        $source = $payable->source;

        return [
            'id' => $payable->id,
            'source' => [
                'type' => $payable->source_type,
                'id' => $payable->source_id,
                'number' => $source->reference(),
                'supplier_invoice' => $source->supplierDocument(),
            ],
            'supplier' => ['id' => $payable->supplier->id, 'name' => $payable->supplier->name],
            'issued_on' => $payable->issued_on->toDateString(),
            'due_date' => $payable->due_date->toDateString(),
            'currency' => $payable->currency,
            'amount' => $payable->amount,
            'amount_paid' => $payable->amount_paid,
            'balance' => $payable->status === PayableStatus::Voided ? '0.00' : (string) $payable->balance(),
            'status' => $payable->status->value,
            'overdue' => $payable->isOverdue($today),
            'days_overdue' => $payable->isOverdue($today) ? (int) $payable->due_date->diffInDays($today) : 0,
        ];
    }
}
