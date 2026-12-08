<?php

namespace App\Expenses;

/** The expense types of the DGII 606 report (ATB-15.11): two digits, "01" to "11". */
final class ExpenseType606
{
    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(fn (int $n): string => sprintf('%02d', $n), range(1, 11));
    }
}
