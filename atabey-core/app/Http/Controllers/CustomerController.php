<?php

namespace App\Http\Controllers;

use App\Http\Requests\Parties\CustomerListRequest;
use App\Http\Requests\Parties\CustomerRequest;
use App\Models\Customer;
use App\Models\Project;
use App\Parties\TaxId;
use App\Sales\CreditSuspension;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Customers of a project (ATB-4.2). Every member reads them; operators create and edit (and
 * deactivate); only the project admin deletes (permissions `customers.*`, see routes/api.php).
 */
class CustomerController extends Controller
{
    public function __construct(private readonly CreditSuspension $suspension) {}

    /** One page of customers by name; `q` looks in name, email, tax number and phones. */
    public function index(CustomerListRequest $request, Project $project): JsonResponse
    {
        $search = $request->string('q')->trim()->toString();
        // Numbers may be typed with dashes or spaces; the table keeps digits only.
        $digits = TaxId::normalize($search);

        $query = Customer::query()
            ->when($search !== '', function ($q) use ($search, $digits): void {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->where(function ($inner) use ($like, $digits): void {
                    $inner->where('name', 'like', $like)->orWhere('email', 'like', $like);
                    if ($digits !== '') {
                        $inner->orWhere('document_number', 'like', '%'.$digits.'%')
                            ->orWhere('phone', 'like', '%'.$digits.'%')
                            ->orWhere('whatsapp', 'like', '%'.$digits.'%');
                    }
                });
            })
            ->when($request->input('status') === 'active', fn ($q) => $q->where('active', true))
            ->when($request->input('status') === 'inactive', fn ($q) => $q->where('active', false))
            ->orderBy('name')->orderBy('id');

        /** @var LengthAwarePaginator<int, Customer> $page */
        $page = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Customer $customer): array => $this->present($customer))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Project $project, Customer $customer): JsonResponse
    {
        return response()->json($this->present($customer));
    }

    public function store(CustomerRequest $request, Project $project): JsonResponse
    {
        $customer = Customer::query()->create($request->payload())->refresh();

        return response()->json($this->present($customer), 201);
    }

    public function update(CustomerRequest $request, Project $project, Customer $customer): JsonResponse
    {
        $data = $request->payload();
        if ($customer->is_internal) {
            // It is always there to be used: it can be renamed but never switched off.
            $data['active'] = true;
        }
        $customer->update($data);

        return response()->json($this->present($customer->refresh()));
    }

    public function destroy(Project $project, Customer $customer): Response|JsonResponse
    {
        if ($customer->is_internal) {
            return response()->json(['message' => __('customers.internal_protected')], 409);
        }

        $customer->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'document_type' => $customer->document_type,
            'document_number' => $customer->document_number,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'whatsapp' => $customer->whatsapp,
            'telegram' => $customer->telegram,
            'preferred_channels' => $customer->preferred_channels,
            'credit_days' => $customer->credit_days,
            'credit_limit' => $customer->credit_limit,
            'suspend_after_days' => $customer->suspend_after_days,
            'credit_suspended' => $this->suspension->isSuspended($customer),
            'active' => $customer->active,
            'is_internal' => $customer->is_internal,
        ];
    }
}
