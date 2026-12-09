<?php

namespace App\Http\Controllers;

use App\Accounting\Books;
use App\Accounting\Reconciliations;
use App\Accounting\Statements;
use App\Export\TableExporter;
use App\Models\Account;
use App\Models\Project;
use App\Reports\ReportTables;
use App\Rules\ExistsInProject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The books for the admin and the accountant (ATB-16.7): journal, ledger of an account and trial
 * balance, for a date range. Needs `accounts.view`. Each can be downloaded as Excel or PDF with the
 * same filters (`format=xlsx|pdf`).
 */
class BooksController extends Controller
{
    /** The most entries a file holds; a screen shows them a page at a time. */
    private const EXPORT_LIMIT = 100000;

    public function __construct(private readonly Books $books, private readonly Statements $statements, private readonly Reconciliations $reconciliations, private readonly TableExporter $exporter) {}

    /** Every entry of the range with its lines, oldest first. */
    public function journal(Request $request, Project $project): JsonResponse|Response
    {
        $data = $request->validate($this->rules() + [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        if (isset($data['format'])) {
            return $this->exporter->download(
                ReportTables::journal($this->books->journal($data['from'] ?? null, $data['to'] ?? null, 1, self::EXPORT_LIMIT)['data'], $data['from'] ?? null, $data['to'] ?? null),
                $data['format'],
            );
        }

        return response()->json($this->books->journal($data['from'] ?? null, $data['to'] ?? null, (int) ($data['page'] ?? 1), (int) ($data['per_page'] ?? 50)));
    }

    /** The movements of one account with its running balance. */
    public function ledger(Request $request, Project $project): JsonResponse|Response
    {
        $data = $request->validate($this->rules() + ['account_id' => ['required', 'integer', new ExistsInProject('accounts')]]);
        $ledger = $this->books->ledger(Account::query()->findOrFail($data['account_id']), $data['from'] ?? null, $data['to'] ?? null);

        if (isset($data['format'])) {
            return $this->exporter->download(ReportTables::ledger($ledger, $data['from'] ?? null, $data['to'] ?? null), $data['format']);
        }

        return response()->json($ledger);
    }

    /** What every account had, was debited and credited, and has. */
    public function trialBalance(Request $request, Project $project): JsonResponse|Response
    {
        $data = $request->validate($this->rules());
        $balance = $this->books->trialBalance($data['from'] ?? null, $data['to'] ?? null);

        if (isset($data['format'])) {
            return $this->exporter->download(ReportTables::trialBalance($balance, $data['from'] ?? null, $data['to'] ?? null), $data['format']);
        }

        return response()->json($balance);
    }

    /** Income, costs and expenses of the range, down to the net profit. */
    public function incomeStatement(Request $request, Project $project): JsonResponse|Response
    {
        $data = $request->validate($this->rules());
        $statement = $this->statements->incomeStatement($data['from'] ?? null, $data['to'] ?? null);

        if (isset($data['format'])) {
            return $this->exporter->download(ReportTables::incomeStatement($statement, $data['from'] ?? null, $data['to'] ?? null), $data['format']);
        }

        return response()->json($statement);
    }

    /** What the project owns, owes and is worth on a date (`to`; `from` is ignored). */
    public function balanceSheet(Request $request, Project $project): JsonResponse|Response
    {
        $data = $request->validate($this->rules());
        $sheet = $this->statements->balanceSheet($data['to'] ?? null);

        if (isset($data['format'])) {
            return $this->exporter->download(ReportTables::balanceSheet($sheet), $data['format']);
        }

        return response()->json($sheet);
    }

    /** What the books show in the control accounts against the lists of receivables, payables and stock. */
    public function reconciliations(Project $project): JsonResponse
    {
        return response()->json($this->reconciliations->today());
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['nullable', Rule::in(TableExporter::FORMATS)],
        ];
    }
}
