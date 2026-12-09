<?php

namespace App\Accounting;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Money\Scale;
use App\Projects\CurrentProject;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reads the books of the current project (ATB-16.7): the journal in date order, the ledger of one
 * account with its running balance, and the trial balance of every account. Reversals are entries
 * like any other, so what was undone nets out by itself. Amounts are pesos with two decimals; a
 * balance is positive when it is a debit and negative when it is a credit.
 */
final class Books
{
    public function __construct(private readonly CurrentProject $current) {}

    /**
     * The entries of a date range with their lines, oldest first, a page at a time.
     *
     * @return array{data: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function journal(?string $from, ?string $to, int $page = 1, int $perPage = 50): array
    {
        $query = JournalEntry::query()
            ->when($from !== null, fn ($q) => $q->where('entry_date', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('entry_date', '<=', $to));
        $total = (clone $query)->count();
        $entries = $query->with('lines.account')->orderBy('entry_date')->orderBy('id')->forPage($page, $perPage)->get();

        return [
            'data' => $entries->map(fn (JournalEntry $entry): array => [
                'id' => $entry->id,
                'entry_date' => $entry->entry_date->toDateString(),
                'description' => $entry->description,
                'source_type' => $entry->source_type,
                'is_reversal' => $entry->reverses_id !== null,
                'lines' => $entry->lines->map(fn ($line): array => [
                    'account' => ['id' => $line->account_id, 'code' => $line->account->code, 'name' => $line->account->name, 'name_en' => $line->account->name_en],
                    'debit' => $line->debit,
                    'credit' => $line->credit,
                ])->all(),
            ])->all(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * The movements of one account in a range, each with the balance after it, starting from the
     * balance the account had the day before the range.
     *
     * @return array{account: array{id: int, code: string, name: string, name_en: string|null}, opening: string, rows: list<array<string, string|int>>, debit: string, credit: string, closing: string}
     */
    public function ledger(Account $account, ?string $from, ?string $to): array
    {
        $opening = $from === null ? BigDecimal::zero() : $this->balanceBefore($account->id, $from);
        $balance = $opening;
        $debit = BigDecimal::zero();
        $credit = BigDecimal::zero();

        $lines = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.project_id', $this->current->id())->where('l.account_id', $account->id)
            ->when($from !== null, fn ($q) => $q->where('e.entry_date', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('e.entry_date', '<=', $to))
            ->orderBy('e.entry_date')->orderBy('e.id')->orderBy('l.id')
            ->get(['e.id as entry_id', 'e.entry_date', 'e.description', 'l.debit', 'l.credit']);

        $rows = [];
        foreach ($lines as $line) {
            $d = BigDecimal::of((string) $line->debit);
            $c = BigDecimal::of((string) $line->credit);
            $debit = $debit->plus($d);
            $credit = $credit->plus($c);
            $balance = $balance->plus($d)->minus($c);
            $rows[] = [
                'entry_id' => (int) $line->entry_id, 'entry_date' => substr((string) $line->entry_date, 0, 10), 'description' => (string) $line->description,
                'debit' => $this->money($d), 'credit' => $this->money($c), 'balance' => $this->money($balance),
            ];
        }

        return [
            'account' => ['id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'name_en' => $account->name_en],
            'opening' => $this->money($opening), 'rows' => $rows,
            'debit' => $this->money($debit), 'credit' => $this->money($credit), 'closing' => $this->money($balance),
        ];
    }

    /**
     * Every account that has a balance or a movement in the range: what it had before, what was
     * debited and credited, and what it has after. The debits and the credits of the whole books
     * are always the same, and the totals say so.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, string>, balanced: bool}
     */
    public function trialBalance(?string $from, ?string $to): array
    {
        $before = $from === null ? [] : $this->sums(null, $this->dayBefore($from));
        $within = $this->sums($from, $to);

        $accounts = Account::query()->orderBy('code')->get();
        $rows = [];
        $totals = ['debit' => BigDecimal::zero(), 'credit' => BigDecimal::zero(), 'debit_balance' => BigDecimal::zero(), 'credit_balance' => BigDecimal::zero()];
        foreach ($accounts as $account) {
            $opening = isset($before[$account->id]) ? $before[$account->id]['debit']->minus($before[$account->id]['credit']) : BigDecimal::zero();
            $debit = $within[$account->id]['debit'] ?? BigDecimal::zero();
            $credit = $within[$account->id]['credit'] ?? BigDecimal::zero();
            $closing = $opening->plus($debit)->minus($credit);
            if ($opening->isZero() && $debit->isZero() && $credit->isZero() && $closing->isZero()) {
                continue;
            }
            $debitBalance = $closing->isPositive() ? $closing : BigDecimal::zero();
            $creditBalance = $closing->isNegative() ? $closing->negated() : BigDecimal::zero();
            $rows[] = [
                'account' => ['id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'name_en' => $account->name_en],
                'opening' => $this->money($opening), 'debit' => $this->money($debit), 'credit' => $this->money($credit),
                'debit_balance' => $this->money($debitBalance), 'credit_balance' => $this->money($creditBalance),
            ];
            $totals['debit'] = $totals['debit']->plus($debit);
            $totals['credit'] = $totals['credit']->plus($credit);
            $totals['debit_balance'] = $totals['debit_balance']->plus($debitBalance);
            $totals['credit_balance'] = $totals['credit_balance']->plus($creditBalance);
        }

        return [
            'rows' => $rows,
            'totals' => array_map(fn (BigDecimal $total): string => $this->money($total), $totals),
            'balanced' => $totals['debit']->isEqualTo($totals['credit']) && $totals['debit_balance']->isEqualTo($totals['credit_balance']),
        ];
    }

    /** What an account stood at the day before a date (debits minus credits). */
    private function balanceBefore(int $accountId, string $date): BigDecimal
    {
        $sums = $this->sums(null, $this->dayBefore($date), $accountId);

        return isset($sums[$accountId]) ? $sums[$accountId]['debit']->minus($sums[$accountId]['credit']) : BigDecimal::zero();
    }

    /**
     * Debits and credits per account over a range (open at either end).
     *
     * @return array<int, array{debit: BigDecimal, credit: BigDecimal}>
     */
    private function sums(?string $from, ?string $to, ?int $accountId = null): array
    {
        $rows = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.project_id', $this->current->id())
            ->when($accountId !== null, fn ($q) => $q->where('l.account_id', $accountId))
            ->when($from !== null, fn ($q) => $q->where('e.entry_date', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('e.entry_date', '<=', $to))
            ->groupBy('l.account_id')->selectRaw('l.account_id, SUM(l.debit) as debit, SUM(l.credit) as credit')->get();

        $sums = [];
        foreach ($rows as $row) {
            $sums[(int) $row->account_id] = ['debit' => BigDecimal::of((string) $row->debit), 'credit' => BigDecimal::of((string) $row->credit)];
        }

        return $sums;
    }

    private function dayBefore(string $date): string
    {
        return Carbon::parse($date)->subDay()->toDateString();
    }

    private function money(BigDecimal $amount): string
    {
        return (string) $amount->toScale(Scale::TOTAL, RoundingMode::HalfUp);
    }
}
