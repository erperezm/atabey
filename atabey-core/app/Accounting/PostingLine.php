<?php

namespace App\Accounting;

use App\Models\Account;
use App\Money\Scale;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** One side of an entry to be posted: an amount on an account, named by the job it does or directly (ATB-16.3). */
final readonly class PostingLine
{
    public BigDecimal $amount;

    /** The account to post on: the one given, or else the one that does the job of the role. */
    private function __construct(public ?AccountRole $role, public ?Account $account, string|BigDecimal $amount, public bool $isDebit)
    {
        $this->amount = BigDecimal::of($amount)->toScale(Scale::TOTAL, RoundingMode::HalfUp);
    }

    public static function debit(AccountRole $role, string|BigDecimal $amount): self
    {
        return new self($role, null, $amount, true);
    }

    public static function credit(AccountRole $role, string|BigDecimal $amount): self
    {
        return new self($role, null, $amount, false);
    }

    /** A debit on a specific account, such as the one an expense category points to. */
    public static function debitAccount(Account $account, string|BigDecimal $amount): self
    {
        return new self(null, $account, $amount, true);
    }

    /** A credit on a specific account, as typed in a manual entry (ATB-16.4). */
    public static function creditAccount(Account $account, string|BigDecimal $amount): self
    {
        return new self(null, $account, $amount, false);
    }
}
