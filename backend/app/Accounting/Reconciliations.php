<?php

namespace App\Accounting;

use App\Money\Scale;
use App\Reports\InventoryValuation;
use App\Stats\FinanceFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * Control reconciliations (ATB-16.9): for what the business keeps outside the books as lists, what
 * customers owe, what it owes suppliers and the stock, the amount the books show in the control
 * accounts must be the same. Any difference points at an entry that was not posted or was posted
 * twice. Amounts are pesos with two decimals; the figures are those of today.
 */
final class Reconciliations
{
    /** Each control: the accounts of the books it is compared with. */
    private const CONTROLS = [
        'receivable' => [AccountRole::Receivable],
        'payable' => [AccountRole::PayableLocal, AccountRole::PayableForeign],
        'inventory' => [AccountRole::Inventory, AccountRole::GoodsInTransit],
    ];

    public function __construct(
        private readonly Books $books,
        private readonly MappedAccounts $mapped,
        private readonly FinanceFigures $finance,
        private readonly InventoryValuation $inventory,
    ) {}

    /**
     * @return array{as_of: string, rows: list<array{control: string, subledger: string, books: string, difference: string, matches: bool}>, matches: bool}
     */
    public function today(): array
    {
        $today = Carbon::today();
        $sums = $this->books->sums(null, $today->toDateString());
        $subledger = [
            'receivable' => $this->total(array_column($this->finance->receivables($today), 'balance')),
            'payable' => $this->total(array_column($this->finance->payables($today), 'balance')),
            'inventory' => BigDecimal::of($this->inventory->for()['total']),
        ];

        $rows = [];
        foreach (self::CONTROLS as $control => $roles) {
            // Assets are debits; what is owed to suppliers is a credit, so its balance is turned round.
            $books = BigDecimal::zero();
            foreach ($roles as $role) {
                $id = $this->mapped->for($role)->id;
                $net = isset($sums[$id]) ? $sums[$id]['debit']->minus($sums[$id]['credit']) : BigDecimal::zero();
                $books = $books->plus($control === 'payable' ? $net->negated() : $net);
            }
            $difference = $books->minus($subledger[$control]);
            $rows[] = [
                'control' => $control, 'subledger' => $this->money($subledger[$control]), 'books' => $this->money($books),
                'difference' => $this->money($difference), 'matches' => $difference->isZero(),
            ];
        }

        return ['as_of' => $today->toDateString(), 'rows' => $rows, 'matches' => ! in_array(false, array_column($rows, 'matches'), true)];
    }

    /**
     * @param  list<BigDecimal>  $amounts
     */
    private function total(array $amounts): BigDecimal
    {
        return array_reduce($amounts, fn (BigDecimal $sum, BigDecimal $amount): BigDecimal => $sum->plus($amount), BigDecimal::zero());
    }

    private function money(BigDecimal $amount): string
    {
        return (string) $amount->toScale(Scale::TOTAL, RoundingMode::HalfUp);
    }
}
