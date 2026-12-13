<?php

namespace App\Http\Controllers;

use App\Accounting\Journal;
use App\Accounting\PostingLine;
use App\Http\Requests\Accounting\ManualEntryRequest;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Project;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Manual entries of the books (ATB-16.4): what is not caused by a sale, a purchase or another
 * document, such as salaries, a loan or depreciation. Only the project admin keeps them. Like every
 * entry they are never edited: a mistake is undone by a mirror entry and typed again.
 */
class JournalEntryController extends Controller
{
    private const SOURCE = 'manual';

    public function __construct(private readonly Journal $journal) {}

    /** The latest manual entries, with their lines and whether they were undone. */
    public function index(Project $project): JsonResponse
    {
        $entries = JournalEntry::query()->where('source_type', self::SOURCE)->whereNull('reverses_id')
            ->with(['lines.account', 'reversal'])->orderByDesc('entry_date')->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $entries->map(fn (JournalEntry $entry): array => $this->present($entry))->all()]);
    }

    public function store(ManualEntryRequest $request, Project $project): JsonResponse
    {
        $accounts = Account::query()->whereIn('id', array_column($request->lines(), 'account_id'))->get()->keyBy('id');
        $lines = [];
        foreach ($request->lines() as $line) {
            $account = $accounts->get($line['account_id']);
            if ($account === null) {
                continue;
            }
            $debit = BigDecimal::of($line['debit']);
            $lines[] = $debit->isPositive() ? PostingLine::debitAccount($account, $debit) : PostingLine::creditAccount($account, $line['credit']);
        }

        $entry = DB::transaction(function () use ($request, $lines): ?JournalEntry {
            // Each manual entry is its own document; the next number keeps them apart.
            $next = (int) JournalEntry::query()->where('source_type', self::SOURCE)->lockForUpdate()->max('source_id') + 1;

            return $this->journal->post(self::SOURCE, $next, Carbon::parse($request->string('entry_date')->toString()), $request->string('description')->toString(), $lines, $request->user()?->id);
        });
        abort_if($entry === null, 422);

        return response()->json($this->present($entry->load(['lines.account', 'reversal'])), 201);
    }

    /** Undoes a manual entry with a mirror entry; doing it twice changes nothing. */
    public function reverse(Request $request, Project $project, JournalEntry $entry): JsonResponse
    {
        // Only the entries typed by hand can be undone here; documents are undone by voiding them.
        abort_unless($entry->source_type === self::SOURCE && $entry->reverses_id === null, 404);

        $this->journal->reverse(self::SOURCE, $entry->source_id, $request->user()?->id);

        return response()->json($this->present($entry->refresh()->load(['lines.account', 'reversal'])));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(JournalEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'entry_date' => $entry->entry_date->toDateString(),
            'description' => $entry->description,
            'reversed' => $entry->reversal !== null,
            'lines' => $entry->lines->map(fn ($line): array => [
                'account' => ['id' => $line->account_id, 'code' => $line->account->code, 'name' => $line->account->name],
                'debit' => $line->debit,
                'credit' => $line->credit,
            ])->all(),
        ];
    }
}
