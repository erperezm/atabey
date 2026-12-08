<?php

namespace Tests\Concerns;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Projects\CurrentProject;
use Brick\Math\BigDecimal;

/** Test helpers to read what the books of `$this->project` hold. */
trait ReadsBooks
{
    /**
     * Net balance (debit less credit) of every account the books touched, by account code; accounts
     * that net to zero are left out.
     *
     * @return array<string, string>
     */
    private function books(): array
    {
        return app(CurrentProject::class)->runAs($this->project, function (): array {
            $net = [];
            foreach (JournalLine::query()->with('account')->get() as $line) {
                $code = $line->account->code;
                $net[$code] = ($net[$code] ?? BigDecimal::zero())->plus($line->debit)->minus($line->credit);
            }
            ksort($net);

            $books = [];
            foreach ($net as $code => $amount) {
                if (! $amount->isZero()) {
                    $books[$code] = (string) $amount->toScale(2);
                }
            }

            return $books;
        });
    }

    private function entryCount(): int
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => JournalEntry::query()->count());
    }
}
