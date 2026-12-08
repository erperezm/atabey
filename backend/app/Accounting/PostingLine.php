<?php

namespace App\Accounting;

use App\Money\Scale;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** One side of an entry to be posted: an amount on the account that does a job (ATB-16.3). */
final readonly class PostingLine
{
    public BigDecimal $amount;

    private function __construct(public AccountRole $role, string|BigDecimal $amount, public bool $isDebit)
    {
        $this->amount = BigDecimal::of($amount)->toScale(Scale::TOTAL, RoundingMode::HalfUp);
    }

    public static function debit(AccountRole $role, string|BigDecimal $amount): self
    {
        return new self($role, $amount, true);
    }

    public static function credit(AccountRole $role, string|BigDecimal $amount): self
    {
        return new self($role, $amount, false);
    }
}
