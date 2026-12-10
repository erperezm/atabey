<?php

namespace App\Http\Controllers;

use App\Http\Requests\Sales\SaleCorrectionRequest;
use App\Http\Requests\Sales\SalePreviewRequest;
use App\Http\Requests\Sales\SaleRequest;
use App\Http\Requests\VoidRequest;
use App\Models\Customer;
use App\Models\Packaging;
use App\Models\Product;
use App\Models\Project;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleLineBatch;
use App\Models\User;
use App\Models\Warehouse;
use App\Numbering\DocumentType;
use App\Sales\CreditSuspension;
use App\Sales\CreditWarnings;
use App\Sales\InvoicePdf;
use App\Sales\SalePayments;
use App\Sales\SaleProcessor;
use App\Sales\SaleVoider;
use App\Warehouse\UserWarehouse;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Invoices of goods sold (ATB-8.1, ATB-8.2). A sale is processed at once: stock, cost and profit included. */
class SaleController extends Controller
{
    public function __construct(
        private readonly SaleProcessor $processor,
        private readonly UserWarehouse $userWarehouse,
        private readonly SaleVoider $voider,
        private readonly SalePayments $payments,
        private readonly CreditWarnings $warnings,
        private readonly CreditSuspension $suspension,
    ) {}

    /** The sales made, newest first; filter by `customer_id`, `from` and `to` (dates). */
    public function index(Request $request, Project $project): JsonResponse
    {
        /** @var LengthAwarePaginator<int, Sale> $page */
        $page = Sale::query()
            ->with(['customer', 'seller', 'warehouse', 'voider', 'corrector'])
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->integer('customer_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('sold_on', '>=', $request->string('from')->toString()))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('sold_on', '<=', $request->string('to')->toString()))
            ->orderByDesc('number')
            ->paginate($request->integer('per_page', 25));

        $showCost = $request->user()?->can('cost.view') === true;

        return response()->json([
            'data' => $page->getCollection()->map(fn (Sale $s): array => $this->present($s, $showCost, false))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, Project $project, Sale $sale): JsonResponse
    {
        return response()->json($this->present($this->loaded($sale), $request->user()?->can('cost.view') === true, true));
    }

    /** The full-page PDF of an invoice, the one that is sent to the customer (ATB-13.7). */
    public function pdf(Project $project, Sale $sale, InvoicePdf $pdf): Response
    {
        $sale = $this->loaded($sale);

        return response($pdf->render($sale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.DocumentType::Invoice->reference((int) $sale->number).'.pdf"',
        ]);
    }

    public function store(SaleRequest $request, Project $project): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $data = $request->validated();

        $this->authorizeChanges($request, $data);
        $this->assertCustomer($data);
        $warehouse = $this->warehouse($project, $user, $data);

        ['sale' => $sale, 'created' => $created] = $this->processor->process($project, $user, $warehouse, $data);

        return response()->json(
            $this->present($this->loaded($sale), $user->can('cost.view') === true, true)
                // A credit sale to a customer over their limit or with overdue invoices still goes through.
                + ['warnings' => $created ? $this->warnings->for($sale) : []],
            $created ? 201 : 200,
        );
    }

    /**
     * What a sale would come to, without saving it (ATB-13.5): prices, discounts, ITBIS and
     * totals as processing would work them out. The same rules on who may change a price apply.
     */
    public function preview(SalePreviewRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();
        $this->authorizeChanges($request, $data);

        return response()->json($this->processor->preview($project, $data));
    }

    /**
     * Corrects a processed sale as an admin (ATB-9.5): same data as a new sale plus the reason.
     * The stock of the old lines goes back and the sale is worked out again; its number stays.
     */
    public function correct(SaleCorrectionRequest $request, Project $project, Sale $sale): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $data = $request->validated();

        $this->authorizeChanges($request, $data);
        $this->assertCustomer($data, $sale->id);
        $warehouse = $this->warehouse($project, $user, array_merge($data, ['warehouse_id' => $data['warehouse_id'] ?? $sale->warehouse_id]));

        $this->processor->correct($project, $sale, $user, $warehouse, $data, (string) $data['reason']);

        return response()->json($this->present($this->loaded($sale), $user->can('cost.view') === true, true));
    }

    /** Voids a sale with a reason (ATB-9.1): the goods go back to their batches, the invoice stays. */
    public function void(VoidRequest $request, Project $project, Sale $sale): JsonResponse
    {
        $this->voider->void($sale, $request->user()?->id, $request->string('reason')->toString());

        return response()->json($this->present($this->loaded($sale), $request->user()?->can('cost.view') === true, true));
    }

    /**
     * Deletes a voided sale after review (ATB-9.2), with its lines. A sale that stands is voided
     * first. The stock movements stay: they are the history, and the void already balanced them.
     */
    public function destroy(Project $project, Sale $sale): Response
    {
        abort_unless($sale->isVoided(), 409, __('sales.delete_only_voided'));

        DB::transaction(function () use ($sale): void {
            $sale->lines()->get()->each(function (SaleLine $line): void {
                $line->batches()->get()->each(fn (SaleLineBatch $batch) => $batch->delete());
                $line->delete();
            });
            $this->payments->forget($sale);
            $sale->delete();
        });

        return response()->noContent();
    }

    /**
     * Only people who may give discounts can type a discount, and a price different from the
     * product's own price counts as one.
     *
     * @param  array<string, mixed>  $data
     */
    private function authorizeChanges(Request $request, array $data): void
    {
        if ($request->user()?->can('discount.give') === true) {
            return;
        }

        /** @var array<int, array<string, mixed>> $lines */
        $lines = $data['lines'];
        foreach ($lines as $index => $line) {
            if (BigDecimal::of((string) ($line['discount_percent'] ?? '0'))->isPositive()) {
                throw ValidationException::withMessages(["lines.{$index}.discount_percent" => __('sales.discount_forbidden')]);
            }
            if (! isset($line['unit_price'])) {
                continue;
            }
            $product = Product::query()->findOrFail($line['product_id']);
            $packaging = isset($line['packaging_id']) ? Packaging::query()->find($line['packaging_id']) : null;
            $standard = SaleProcessor::standardPrice($product, $packaging);
            // Without a price of its own, the seller has to type one; that is not a discount.
            if ($standard !== null && ! BigDecimal::of((string) $line['unit_price'])->isEqualTo($standard)) {
                throw ValidationException::withMessages(["lines.{$index}.unit_price" => __('sales.price_forbidden')]);
            }
        }
    }

    /** @param  array<string, mixed>  $data */
    private function assertCustomer(array $data, ?int $exceptSaleId = null): void
    {
        if (isset($data['customer_id'])) {
            $customer = Customer::query()->findOrFail($data['customer_id']);
            if (! $customer->active) {
                throw ValidationException::withMessages(['customer_id' => __('sales.customer_inactive')]);
            }
            // Credit is suspended for a customer with invoices overdue too long; cash still goes.
            if ($data['payment_type'] === 'credit' && $this->suspension->isSuspended($customer, $exceptSaleId)) {
                throw ValidationException::withMessages(['customer_id' => __('sales.credit_suspended')]);
            }
        } elseif ($data['payment_type'] === 'credit') {
            throw ValidationException::withMessages(['customer_id' => __('sales.customer_required')]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function warehouse(Project $project, User $user, array $data): Warehouse
    {
        if (! isset($data['warehouse_id'])) {
            return $this->userWarehouse->for($project, $user);
        }
        $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);
        if (! $warehouse->active) {
            throw ValidationException::withMessages(['warehouse_id' => __('sales.warehouse_inactive')]);
        }

        return $warehouse;
    }

    private function loaded(Sale $sale): Sale
    {
        return Sale::query()
            ->with(['project', 'customer', 'seller', 'warehouse', 'voider', 'corrector', 'lines.product', 'lines.packaging', 'lines.batches'])
            ->findOrFail($sale->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Sale $sale, bool $showCost, bool $withLines): array
    {
        $row = [
            'id' => $sale->id,
            'number' => $sale->number,
            'reference' => DocumentType::Invoice->reference($sale->number),
            'sold_on' => $sale->sold_on->toDateString(),
            'payment_type' => $sale->payment_type,
            'due_date' => $sale->due_date?->toDateString(),
            'amount_paid' => $sale->amount_paid,
            'customer' => $sale->customer === null ? null : ['id' => $sale->customer->id, 'name' => $sale->customer->name],
            'seller' => ['id' => $sale->seller->id, 'name' => $sale->seller->name],
            'warehouse' => ['id' => $sale->warehouse->id, 'name' => $sale->warehouse->name],
            'note' => $sale->note,
            'voided' => $sale->voidSummary(),
            'corrected' => $sale->correctionSummary(),
            'subtotal' => $sale->subtotal,
            'discount_total' => $sale->discount_total,
            'itbis_total' => $sale->itbis_total,
            'total' => $sale->total,
            'created_at' => $sale->created_at?->toIso8601String(),
        ];

        // What the goods cost and what is left over are shown only to those who may see costs.
        if ($showCost) {
            $row['cost_total'] = $sale->cost_total;
            $row['profit_total'] = $sale->profit_total;
        }

        if ($withLines) {
            // What a printed invoice shows about who sells and who buys (ATB-13.7).
            $row['issuer'] = ['name' => $sale->project->name, 'tax_id' => $sale->project->tax_id, 'address' => $sale->project->address];
            $row['customer_document'] = $sale->customer?->document_number;
            $row['lines'] = $sale->lines->map(fn (SaleLine $line): array => $this->presentLine($line, $showCost))->values();
        }

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentLine(SaleLine $line, bool $showCost): array
    {
        $row = [
            'id' => $line->id,
            'position' => $line->position,
            'product' => ['id' => $line->product->id, 'code' => $line->product->code, 'name' => $line->product->name],
            'packaging' => $line->packaging === null ? null : ['id' => $line->packaging->id, 'name' => $line->packaging->name],
            'quantity' => $line->quantity,
            'base_quantity' => $line->base_quantity,
            'unit_price' => $line->unit_price,
            'discount_percent' => $line->discount_percent,
            'itbis_rate' => $line->itbis_rate,
            'discount_amount' => $line->discount_amount,
            'net_amount' => $line->net_amount,
            'itbis_amount' => $line->itbis_amount,
            'total' => $line->total,
            'batches' => $line->batches->map(fn ($b): array => [
                'batch_id' => $b->batch_id, 'location_id' => $b->location_id, 'quantity' => $b->quantity,
            ] + ($showCost ? ['unit_cost' => $b->unit_cost] : []))->values(),
        ];

        if ($showCost) {
            $row['cost'] = $line->cost;
        }

        return $row;
    }
}
