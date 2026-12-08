<?php

namespace App\Http\Controllers;

use App\Http\Requests\Payables\StatementRequest;
use App\Models\Project;
use App\Models\Supplier;
use App\Payables\SupplierStatement;
use Illuminate\Http\JsonResponse;

/**
 * The statement of a supplier: its invoices, the payments made and the balance (ATB-10.3).
 * Needs `payables.view` (see routes/api.php).
 */
class SupplierStatementController extends Controller
{
    public function __invoke(StatementRequest $request, Project $project, Supplier $supplier, SupplierStatement $statement): JsonResponse
    {
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;

        return response()->json([
            'supplier' => ['id' => $supplier->id, 'name' => $supplier->name, 'document_number' => $supplier->document_number],
            'from' => $from,
            'to' => $to,
        ] + $statement->for($supplier, $from, $to));
    }
}
