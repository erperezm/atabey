<?php

namespace App\Http\Controllers;

use App\Http\Requests\Receivables\CustomerPaymentListRequest;
use App\Http\Requests\Receivables\CustomerPaymentRequest;
use App\Http\Requests\VoidRequest;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\Project;
use App\Numbering\DocumentType;
use App\Receivables\CustomerCollector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Collections from customers (ATB-11.2): recording one applies it to the credit invoices it
 * names; voiding it (with a reason) makes them owe the money again. A collection is never
 * edited: a wrong one is voided and recorded again. What a cash sale took at the till belongs
 * to its sale and does not appear here. Permissions are `customer_payments.*`.
 */
class CustomerPaymentController extends Controller
{
    public function __construct(private readonly CustomerCollector $collector) {}

    /** One page of collections, newest first. */
    public function index(CustomerPaymentListRequest $request, Project $project): JsonResponse
    {
        $query = CustomerPayment::query()->whereNull('sale_id')
            ->with(['customer', 'creator', 'voider', 'allocations.sale'])
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->integer('customer_id')))
            ->when($request->has('voided'), fn ($q) => $request->boolean('voided') ? $q->whereNotNull('voided_at') : $q->whereNull('voided_at'))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('paid_on', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('paid_on', '<=', $request->input('to')))
            ->orderByDesc('paid_on')->orderByDesc('id');

        /** @var LengthAwarePaginator<int, CustomerPayment> $page */
        $page = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (CustomerPayment $p): array => $this->present($p))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Project $project, CustomerPayment $customerPayment): JsonResponse
    {
        abort_if($customerPayment->sale_id !== null, 404);

        return response()->json($this->present($this->fresh($customerPayment)));
    }

    public function store(CustomerPaymentRequest $request, Project $project): JsonResponse
    {
        /** @var array{customer_id: int, paid_on: string, method: string, reference?: string|null, note?: string|null, allocations: list<array{sale_id: int, amount: string}>} $data */
        $data = $request->validated();
        $payment = $this->collector->collect($project, $data, $request->user()?->id);

        return response()->json($this->present($this->fresh($payment)), 201);
    }

    /** Voids a collection with a reason: the invoices it paid are owed again. */
    public function void(VoidRequest $request, Project $project, CustomerPayment $customerPayment): JsonResponse
    {
        $this->collector->void($customerPayment, $request->user()?->id, $request->string('reason')->toString());

        return response()->json($this->present($this->fresh($customerPayment)));
    }

    /** A voided collection, once reviewed, is deleted; one that still counts is voided first. */
    public function destroy(Project $project, CustomerPayment $customerPayment): Response|JsonResponse
    {
        if ($customerPayment->sale_id !== null || ! $customerPayment->isVoided()) {
            return response()->json(['message' => __('receivables.payment_not_voided')], 409);
        }

        $customerPayment->allocations()->each(fn (CustomerPaymentAllocation $a) => $a->delete());
        $customerPayment->delete();

        return response()->noContent();
    }

    private function fresh(CustomerPayment $payment): CustomerPayment
    {
        return $payment->refresh()->load(['customer', 'creator', 'voider', 'allocations.sale']);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(CustomerPayment $payment): array
    {
        return [
            'id' => $payment->id,
            'number' => $payment->reference(),
            'customer' => $payment->customer === null ? null : ['id' => $payment->customer->id, 'name' => $payment->customer->name],
            'paid_on' => $payment->paid_on->toDateString(),
            'method' => $payment->method->value,
            'reference' => $payment->reference,
            'amount' => $payment->amount,
            'note' => $payment->note,
            'created_by' => $payment->creator === null ? null : ['id' => $payment->creator->id, 'name' => $payment->creator->name],
            'voided' => $payment->voidSummary(),
            'allocations' => $payment->allocations->map(fn (CustomerPaymentAllocation $a): array => [
                'sale_id' => $a->sale_id,
                'invoice' => DocumentType::Invoice->reference($a->sale->number),
                'applied' => $a->applied,
            ])->values()->all(),
        ];
    }
}
