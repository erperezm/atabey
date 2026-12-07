<?php

namespace App\Money;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the Blueprint macros that give every migration the same column types for money,
 * quantities and rates (ATB-0.10), so nobody picks a type by hand.
 *
 *     $table->total('subtotal');          // DECIMAL(15,2)
 *     $table->unitAmount('unit_cost');    // DECIMAL(15,4)
 *     $table->quantity('quantity');       // DECIMAL(15,3)
 *     $table->rate('discount_rate');      // DECIMAL(15,6)
 *     $table->documentCurrency();         // currency CHAR(3) + exchange_rate DECIMAL(15,6)
 */
class MoneyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Blueprint::macro('total', fn (string $column) => $this->decimal($column, 15, Scale::TOTAL));
        Blueprint::macro('unitAmount', fn (string $column) => $this->decimal($column, 15, Scale::UNIT));
        Blueprint::macro('quantity', fn (string $column) => $this->decimal($column, 15, Scale::QUANTITY));
        Blueprint::macro('rate', fn (string $column) => $this->decimal($column, 15, Scale::RATE));

        // A document stores its currency and the exchange rate to DOP used when it was issued
        // (1.000000 for documents in DOP), so history never changes when the daily rate does.
        Blueprint::macro('documentCurrency', function (): void {
            $this->char('currency', 3);
            $this->decimal('exchange_rate', 15, Scale::RATE)->default('1.000000');
        });
    }
}
