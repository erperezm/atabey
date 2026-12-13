<?php

namespace App\Http\Controllers;

use App\Http\Requests\Payables\SupplierPaymentListRequest;
use App\Http\Requests\Payables\SupplierPaymentRequest;
use App\Http\Requests\VoidRequest;
use App\Models\Project;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAllocation;
use App\Payables\SupplierPayer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Payments to suppliers (ATB-10.2): recording one applies it to the debts it names; voiding it
 * (with a reason) owes them again. A payment is never edited: a wrong one is voided and
 * recorded again. Permissions are `supplier_payments.*` (see routes/api.php).
 */
class SupplierPaymentController extends Controller
{
    public function __construct(private readonly SupplierPayer $payer) {}

    /** One page of payments, newest first. */
    public function index(SupplierPaymentListRequest $request, Project $project): JsonResponse
    {
        $query = SupplierPayment::query()
            ->with(['supplier', 'creator', 'voider', 'allocations.payable.source'])
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
            ->when($request->has('voided'), fn ($q) => $request->boolean('voided') ? $q->whereNotNull('voided_at') : $q->whereNull('voided_at'))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('paid_on', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('paid_on', '<=', $request->input('to')))
            ->orderByDesc('paid_on')->orderByDesc('id');

        /** @var LengthAwarePaginator<int, SupplierPayment> $page */
        $page = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (SupplierPayment $p): array => $this->present($p))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Project $project, SupplierPayment $supplierPayment): JsonResponse
    {
        return response()->json($this->present($this->fresh($supplierPayment)));
    }

    public function store(SupplierPaymentRequest $request, Project $project): JsonResponse
    {
        /** @var array{supplier_id: int, paid_on: string, method: string, reference?: string|null, currency: string, note?: string|null, allocations: list<array{payable_id: int, amount: string}>} $data */
        $data = $request->validated();
        $payment = $this->payer->pay($project, $data, $request->user()?->id);

        return response()->json($this->present($this->fresh($payment)), 201);
    }

    /** Voids a payment with a reason: what it paid is owed again. */
    public function void(VoidRequest $request, Project $project, SupplierPayment $supplierPayment): JsonResponse
    {
        $this->payer->void($supplierPayment, $request->user()?->id, $request->string('reason')->toString());

        return response()->json($this->present($this->fresh($supplierPayment)));
    }

    /** A voided payment, once reviewed, is deleted; one that still counts is voided first. */
    public function destroy(Project $project, SupplierPayment $supplierPayment): Response|JsonResponse
    {
        if (! $supplierPayment->isVoided()) {
            return response()->json(['message' => __('payables.payment_not_voided')], 409);
        }

        $supplierPayment->allocations()->each(fn (SupplierPaymentAllocation $a) => $a->delete());
        $supplierPayment->delete();

        return response()->noContent();
    }

    private function fresh(SupplierPayment $payment): SupplierPayment
    {
        return $payment->refresh()->load(['supplier', 'creator', 'voider', 'allocations.payable.source']);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SupplierPayment $payment): array
    {
        return [
            'id' => $payment->id,
            'number' => $payment->reference(),
            'supplier' => ['id' => $payment->supplier->id, 'name' => $payment->supplier->name],
            'paid_on' => $payment->paid_on->toDateString(),
            'method' => $payment->method->value,
            'reference' => $payment->reference,
            'currency' => $payment->currency,
            'exchange_rate' => $payment->exchange_rate,
            'amount' => $payment->amount,
            'amount_dop' => $payment->amount_dop,
            'note' => $payment->note,
            'created_by' => $payment->creator === null ? null : ['id' => $payment->creator->id, 'name' => $payment->creator->name],
            'voided' => $payment->voidSummary(),
            'allocations' => $payment->allocations->map(fn (SupplierPaymentAllocation $a): array => [
                'payable_id' => $a->payable_id,
                'document' => $a->payable->source->reference(),
                'currency' => $a->payable->currency,
                'applied' => $a->applied,
                'paid' => $a->paid,
                'exchange_difference' => $a->exchange_difference,
            ])->values()->all(),
        ];
    }
}
