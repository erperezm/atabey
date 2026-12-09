<?php

namespace App\Http\Controllers;

use App\Http\Requests\Sales\CustomerReturnRequest;
use App\Models\CustomerReturn;
use App\Models\CustomerReturnLine;
use App\Models\Project;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Numbering\DocumentType;
use App\Sales\ReturnProcessor;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Customer returns (ATB-8.4). An operator picks what came back from a sale; the goods return to
 * their batch and the customer's balance, or the money handed back, is adjusted. Permissions are
 * `sale_returns.*` (see routes/api.php). The cost of the goods is shown only to who may see costs.
 */
class CustomerReturnController extends Controller
{
    public function __construct(private readonly ReturnProcessor $returns) {}

    /** One page of returns, newest first; `sale_id` limits it to one sale. */
    public function index(Request $request, Project $project): JsonResponse
    {
        $request->validate(['sale_id' => ['nullable', 'integer'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        /** @var LengthAwarePaginator<int, CustomerReturn> $page */
        $page = CustomerReturn::query()->with(['sale', 'customer', 'creator'])
            ->when($request->filled('sale_id'), fn ($q) => $q->where('sale_id', $request->integer('sale_id')))
            ->orderByDesc('returned_on')->orderByDesc('id')->paginate($request->integer('per_page', 25));
        $showCost = (bool) $request->user()?->can('cost.view');

        return response()->json([
            'data' => $page->getCollection()->map(fn (CustomerReturn $r): array => $this->present($r, $showCost, false))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, Project $project, CustomerReturn $customerReturn): JsonResponse
    {
        $customerReturn->load(['sale', 'customer', 'creator', 'lines.saleLine.product', 'lines.saleLine.packaging']);

        return response()->json($this->present($customerReturn, (bool) $request->user()?->can('cost.view'), true));
    }

    /** What of a sale can still come back, line by line, and what the customer still owes on it. */
    public function returnable(Project $project, Sale $sale): JsonResponse
    {
        $sale->load(['customer', 'lines.product', 'lines.packaging']);
        $returned = CustomerReturnLine::query()->whereIn('sale_line_id', $sale->lines->pluck('id'))
            ->selectRaw('sale_line_id, SUM(quantity) as quantity')->groupBy('sale_line_id')->pluck('quantity', 'sale_line_id');

        return response()->json([
            'sale' => [
                'id' => $sale->id,
                'reference' => DocumentType::Invoice->reference($sale->number),
                'sold_on' => $sale->sold_on->toDateString(),
                'payment_type' => $sale->payment_type,
                'customer' => $sale->customer === null ? null : ['id' => $sale->customer->id, 'name' => $sale->customer->name],
                'voided' => $sale->isVoided(),
                // What the customer still owes on a credit sale: the return takes it down first.
                'owed' => $sale->payment_type === 'credit' ? (string) BigDecimal::of($sale->total)->minus($sale->amount_paid)->toScale(2) : '0.00',
            ],
            'lines' => $sale->lines->map(fn (SaleLine $line): array => [
                'sale_line_id' => $line->id,
                'product' => ['id' => $line->product->id, 'code' => $line->product->code, 'name' => $line->product->name],
                'packaging' => $line->packaging === null ? null : ['id' => $line->packaging->id, 'name' => $line->packaging->name],
                'unit_price' => $line->unit_price,
                'total' => $line->total,
                'sold' => $line->quantity,
                'returned' => (string) BigDecimal::of((string) ($returned[$line->id] ?? '0'))->toScale(3),
                'remaining' => (string) BigDecimal::of($line->quantity)->minus((string) ($returned[$line->id] ?? '0'))->toScale(3),
            ])->values(),
        ]);
    }

    public function store(CustomerReturnRequest $request, Project $project, Sale $sale): JsonResponse
    {
        /** @var array{returned_on: string, reason: string, refund_method?: string|null, lines: list<array{sale_line_id: int, quantity: string|int|float}>} $data */
        $data = $request->validated();
        $return = $this->returns->process($project, $sale, $request->user()?->id, $data);

        return response()->json($this->present($return->load(['sale', 'customer', 'creator']), (bool) $request->user()?->can('cost.view'), true), 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(CustomerReturn $return, bool $showCost, bool $withLines): array
    {
        $row = [
            'id' => $return->id,
            'number' => $return->number,
            'reference' => DocumentType::SaleReturn->reference($return->number),
            'returned_on' => $return->returned_on->toDateString(),
            'reason' => $return->reason,
            'sale' => ['id' => $return->sale->id, 'reference' => DocumentType::Invoice->reference($return->sale->number)],
            'customer' => $return->customer === null ? null : ['id' => $return->customer->id, 'name' => $return->customer->name],
            'subtotal' => $return->subtotal,
            'itbis_total' => $return->itbis_total,
            'total' => $return->total,
            'balance_applied' => $return->balance_applied,
            'refunded' => $return->refunded,
            'refund_method' => $return->refund_method?->value,
            'created_by' => $return->creator === null ? null : ['id' => $return->creator->id, 'name' => $return->creator->name],
        ];
        if ($showCost) {
            $row['cost_total'] = $return->cost_total;
        }
        if ($withLines) {
            $row['lines'] = $return->lines->map(fn (CustomerReturnLine $line): array => [
                'sale_line_id' => $line->sale_line_id,
                'product' => ['id' => $line->saleLine->product->id, 'code' => $line->saleLine->product->code, 'name' => $line->saleLine->product->name],
                'packaging' => $line->saleLine->packaging === null ? null : ['id' => $line->saleLine->packaging->id, 'name' => $line->saleLine->packaging->name],
                'quantity' => $line->quantity,
                'net_amount' => $line->net_amount,
                'itbis_amount' => $line->itbis_amount,
                'total' => $line->total,
            ] + ($showCost ? ['cost' => $line->cost] : []))->values();
        }

        return $row;
    }
}
