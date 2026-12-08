<?php

namespace App\Http\Controllers;

use App\Http\Requests\Receivables\StatementRequest;
use App\Models\Customer;
use App\Models\Project;
use App\Receivables\CustomerStatement;
use Illuminate\Http\JsonResponse;

/**
 * The statement of a customer: its credit invoices, the collections and the balance (ATB-11.3).
 * Needs `receivables.view` (see routes/api.php).
 */
class CustomerStatementController extends Controller
{
    public function __invoke(StatementRequest $request, Project $project, Customer $customer, CustomerStatement $statement): JsonResponse
    {
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;

        return response()->json([
            'customer' => ['id' => $customer->id, 'name' => $customer->name, 'document_number' => $customer->document_number],
            'from' => $from,
            'to' => $to,
        ] + $statement->for($customer, $from, $to));
    }
}
