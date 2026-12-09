<?php

namespace App\Http\Controllers;

use App\Accounting\Books;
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

    public function __construct(private readonly Books $books, private readonly TableExporter $exporter) {}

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
