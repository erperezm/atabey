<?php

namespace App\Http\Controllers;

use App\Http\Requests\Parties\SupplierListRequest;
use App\Http\Requests\Parties\SupplierRequest;
use App\Models\Expense;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\PurchaseExpense;
use App\Models\RecurringExpense;
use App\Models\Supplier;
use App\Parties\TaxId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Suppliers of a project (ATB-4.1). Every member reads them; operators create and edit (and
 * deactivate); only the project admin deletes (permissions `suppliers.*`, see routes/api.php).
 */
class SupplierController extends Controller
{
    /** One page of suppliers by name; `q` looks in name, contact and tax number. */
    public function index(SupplierListRequest $request, Project $project): JsonResponse
    {
        $search = $request->string('q')->trim()->toString();
        // A tax number may be typed with dashes; the table keeps digits only.
        $digits = TaxId::normalize($search);

        $query = Supplier::query()
            ->when($search !== '', function ($q) use ($search, $digits): void {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->where(function ($inner) use ($like, $digits): void {
                    $inner->where('name', 'like', $like)->orWhere('contact_name', 'like', $like);
                    if ($digits !== '') {
                        $inner->orWhere('document_number', 'like', '%'.$digits.'%');
                    }
                });
            })
            ->when($request->input('status') === 'active', fn ($q) => $q->where('active', true))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where('active', false))
            ->orderBy('name')->orderBy('id');

        /** @var LengthAwarePaginator<int, Supplier> $page */
        $page = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Supplier $supplier): array => $this->present($supplier))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Project $project, Supplier $supplier): JsonResponse
    {
        return response()->json($this->present($supplier));
    }

    public function store(SupplierRequest $request, Project $project): JsonResponse
    {
        $supplier = Supplier::query()->create($request->validated())->refresh();

        return response()->json($this->present($supplier), 201);
    }

    public function update(SupplierRequest $request, Project $project, Supplier $supplier): JsonResponse
    {
        $supplier->update($request->validated());

        return response()->json($this->present($supplier->refresh()));
    }

    /** A supplier with expenses or purchases is kept, so no document loses who it was paid or owed to. */
    public function destroy(Project $project, Supplier $supplier): Response|JsonResponse
    {
        if (Expense::query()->where('supplier_id', $supplier->id)->exists()
            || Purchase::query()->where('supplier_id', $supplier->id)->exists()
            || PurchaseExpense::query()->where('supplier_id', $supplier->id)->exists()
            || RecurringExpense::query()->where('supplier_id', $supplier->id)->exists()) {
            return response()->json(['message' => __('parties.supplier_in_use')], 409);
        }

        $supplier->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Supplier $supplier): array
    {
        return [
            'id' => $supplier->id,
            'document_type' => $supplier->document_type,
            'document_number' => $supplier->document_number,
            'name' => $supplier->name,
            'contact_name' => $supplier->contact_name,
            'phone' => $supplier->phone,
            'email' => $supplier->email,
            'currency' => $supplier->currency,
            'credit_days' => $supplier->credit_days,
            'lead_time_days' => $supplier->lead_time_days,
            'active' => $supplier->active,
        ];
    }
}
