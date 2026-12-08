<?php

namespace App\Expenses;

use App\Money\Currency;
use App\Money\DailyRates;
use App\Money\Money;
use App\Money\Scale;

/**
 * What an expense is worth in pesos (ATB-5.8). A peso expense uses rate 1; a dollar expense
 * takes the rate of the day, and without it nothing in dollars can be saved (ATB-2.7).
 */
final class ExpenseAmounts
{
    public function __construct(private readonly DailyRates $rates) {}

    /**
     * @return array{exchange_rate: string, amount_dop: string}
     */
    public function for(Currency $currency, string $amount): array
    {
        if ($currency === Currency::DOP) {
            return ['exchange_rate' => '1.000000', 'amount_dop' => Money::of($amount, $currency)->amount(Scale::TOTAL)];
        }

        $rate = $this->rates->requireToday();
        $pesos = $rate->convert(Money::of($amount, $currency), Currency::DOP);

        return ['exchange_rate' => $rate->value(), 'amount_dop' => $pesos->amount(Scale::TOTAL)];
    }
}
