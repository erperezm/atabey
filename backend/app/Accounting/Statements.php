<?php

namespace App\Accounting;

use App\Models\Account;
use App\Money\Scale;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The financial statements of the current project (ATB-16.8), read from the same sums as the trial
 * balance: the income statement for a date range and the balance sheet as of a date. Amounts are
 * pesos with two decimals and always shown in their natural sign: income, liabilities and equity as
 * credits, costs, expenses and assets as debits, so a loss or a negative balance reads as negative.
 */
final class Statements
{
    public function __construct(private readonly Books $books) {}

    /**
     * Income minus costs gives the gross profit; minus expenses gives the net profit.
     *
     * @return array{sections: array<string, list<array<string, mixed>>>, totals: array<string, string>}
     */
    public function incomeStatement(?string $from, ?string $to): array
    {
        $sums = $this->books->sums($from, $to);
        $sections = $this->sections($sums, [AccountType::Income, AccountType::Cost, AccountType::Expense]);
        $income = $this->total($sections['income']);
        $cost = $this->total($sections['cost']);
        $expense = $this->total($sections['expense']);
        $gross = $income->minus($cost);

        return [
            'sections' => $this->present($sections),
            'totals' => [
                'income' => $this->money($income), 'cost' => $this->money($cost), 'gross_profit' => $this->money($gross),
                'expense' => $this->money($expense), 'net_profit' => $this->money($gross->minus($expense)),
            ],
        ];
    }

    /**
     * Assets against liabilities plus equity, where the equity includes the result of the books up
     * to the date (nothing is closed into equity, so the result is worked out here).
     *
     * @return array{as_of: string|null, sections: array<string, list<array<string, mixed>>>, totals: array<string, string>, balanced: bool}
     */
    public function balanceSheet(?string $asOf): array
    {
        $sums = $this->books->sums(null, $asOf);
        $sections = $this->sections($sums, [AccountType::Asset, AccountType::Liability, AccountType::Equity, AccountType::Income, AccountType::Cost, AccountType::Expense]);
        $result = $this->total($sections['income'])->minus($this->total($sections['cost']))->minus($this->total($sections['expense']));
        $assets = $this->total($sections['asset']);
        $liabilities = $this->total($sections['liability']);
        $equity = $this->total($sections['equity'])->plus($result);
        $both = $liabilities->plus($equity);

        return [
            'as_of' => $asOf,
            'sections' => $this->present(array_intersect_key($sections, array_flip(['asset', 'liability', 'equity']))),
            'totals' => [
                'assets' => $this->money($assets), 'liabilities' => $this->money($liabilities), 'equity' => $this->money($equity),
                'result' => $this->money($result), 'liabilities_equity' => $this->money($both),
            ],
            'balanced' => $assets->isEqualTo($both),
        ];
    }

    /**
     * Groups the balance of every account that has one by the type of the account.
     *
     * @param  array<int, array{debit: BigDecimal, credit: BigDecimal}>  $sums
     * @param  list<AccountType>  $types
     * @return array<string, list<array{account: Account, amount: BigDecimal}>>
     */
    private function sections(array $sums, array $types): array
    {
        $sections = [];
        foreach ($types as $type) {
            $sections[$type->value] = [];
        }
        foreach (Account::query()->whereIn('type', array_map(fn (AccountType $t): string => $t->value, $types))->orderBy('code')->get() as $account) {
            if (! isset($sums[$account->id])) {
                continue;
            }
            $net = $sums[$account->id]['debit']->minus($sums[$account->id]['credit']);
            // Assets, costs and expenses grow with debits; the rest grow with credits.
            $amount = in_array($account->type, [AccountType::Asset, AccountType::Cost, AccountType::Expense], true) ? $net : $net->negated();
            if ($amount->isZero()) {
                continue;
            }
            $sections[$account->type->value][] = ['account' => $account, 'amount' => $amount];
        }

        return $sections;
    }

    /**
     * @param  list<array{account: Account, amount: BigDecimal}>  $rows
     */
    private function total(array $rows): BigDecimal
    {
        return array_reduce($rows, fn (BigDecimal $sum, array $row): BigDecimal => $sum->plus($row['amount']), BigDecimal::zero());
    }

    /**
     * @param  array<string, list<array{account: Account, amount: BigDecimal}>>  $sections
     * @return array<string, list<array<string, mixed>>>
     */
    private function present(array $sections): array
    {
        return array_map(fn (array $rows): array => array_map(fn (array $row): array => [
            'account' => ['id' => $row['account']->id, 'code' => $row['account']->code, 'name' => $row['account']->name, 'name_en' => $row['account']->name_en],
            'amount' => $this->money($row['amount']),
        ], $rows), $sections);
    }

    private function money(BigDecimal $amount): string
    {
        return (string) $amount->toScale(Scale::TOTAL, RoundingMode::HalfUp);
    }
}
