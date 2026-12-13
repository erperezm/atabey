<?php

namespace App\Accounting;

use App\Models\JournalEntry;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Writes the books of the current project (ATB-16.3, ATB-16.5). Every entry balances: the debits
 * and the credits are the same amount, or nothing is written. Entries are never changed; a document
 * that changes is reversed and posted again, and one that is voided is reversed.
 *
 * Call it inside the transaction of the operation, so the document and its entry exist together.
 */
final class Journal
{
    public function __construct(private readonly MappedAccounts $accounts, private readonly Periods $periods) {}

    /**
     * Posts the entry of a document, replacing the one it had: a corrected document leaves the old
     * entry reversed and a new one in its place. A document with nothing to post just loses its entries.
     *
     * @param  list<PostingLine>  $lines
     */
    public function post(string $sourceType, int $sourceId, CarbonInterface $date, string $description, array $lines, ?int $userId): ?JournalEntry
    {
        return DB::transaction(function () use ($sourceType, $sourceId, $date, $description, $lines, $userId): ?JournalEntry {
            $this->reverse($sourceType, $sourceId, $userId);

            $lines = array_values(array_filter($lines, fn (PostingLine $line): bool => ! $line->amount->isZero()));
            if ($lines === []) {
                return null;
            }
            $this->periods->assertOpen($date);
            $this->assertBalanced($lines, $sourceType, $sourceId);

            $entry = JournalEntry::query()->create([
                'entry_date' => $date->toDateString(), 'source_type' => $sourceType, 'source_id' => $sourceId,
                'description' => $description, 'created_by' => $userId,
            ]);
            foreach ($lines as $line) {
                $entry->lines()->create([
                    'account_id' => $line->account->id ?? $this->accounts->for($line->role ?? throw new LogicException('A posting line needs a role or an account.'))->id,
                    'debit' => (string) ($line->isDebit ? $line->amount : BigDecimal::zero()->toScale(2)),
                    'credit' => (string) ($line->isDebit ? BigDecimal::zero()->toScale(2) : $line->amount),
                ]);
            }

            return $entry;
        });
    }

    /**
     * Undoes the live entries of a document by adding a mirror of each (debits and credits swapped).
     * Doing it again changes nothing, so a voided document is reversed once.
     */
    public function reverse(string $sourceType, int $sourceId, ?int $userId): void
    {
        $live = JournalEntry::query()
            ->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->whereNull('reverses_id')->whereDoesntHave('reversal')
            ->with('lines')->get();

        foreach ($live as $entry) {
            // A closed month cannot change, not even to undo what was posted in it.
            $this->periods->assertOpen($entry->entry_date);
            $mirror = JournalEntry::query()->create([
                'entry_date' => $entry->entry_date->toDateString(), 'source_type' => $sourceType, 'source_id' => $sourceId,
                'description' => $entry->description, 'reverses_id' => $entry->id, 'created_by' => $userId,
            ]);
            foreach ($entry->lines as $line) {
                $mirror->lines()->create(['account_id' => $line->account_id, 'debit' => $line->credit, 'credit' => $line->debit]);
            }
        }
    }

    /**
     * @param  list<PostingLine>  $lines
     */
    private function assertBalanced(array $lines, string $sourceType, int $sourceId): void
    {
        $debits = BigDecimal::zero();
        $credits = BigDecimal::zero();
        foreach ($lines as $line) {
            $line->isDebit ? $debits = $debits->plus($line->amount) : $credits = $credits->plus($line->amount);
        }
        if (! $debits->isEqualTo($credits)) {
            throw new LogicException("Entry for {$sourceType} #{$sourceId} does not balance: debits {$debits}, credits {$credits}.");
        }
    }
}
