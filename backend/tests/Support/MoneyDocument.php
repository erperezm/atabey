<?php

namespace Tests\Support;

use App\Money\Money;
use App\Money\MoneyCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Test-only model that stores amounts through {@see MoneyCast}.
 *
 * @property int $id
 * @property string $currency
 * @property string $exchange_rate
 * @property string $quantity
 * @property Money $total
 * @property Money $unit_price
 */
#[Fillable(['total', 'unit_price', 'quantity', 'exchange_rate', 'discount_rate'])]
class MoneyDocument extends Model
{
    protected $table = 'money_documents';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total' => MoneyCast::class.':currency,2',
            'unit_price' => MoneyCast::class.':currency,4',
        ];
    }
}
