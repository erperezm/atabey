<?php

namespace App\Money;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Reads and writes a DECIMAL column plus its currency column as one {@see Money}.
 *
 *     protected function casts(): array
 *     {
 *         return [
 *             'total' => MoneyCast::class.':currency,2',       // column `currency`, 2 decimals
 *             'unit_price' => MoneyCast::class.':currency,4',
 *         ];
 *     }
 *
 * Saving a Money with more decimals than the column keeps throws, so nothing is rounded behind
 * your back: call `->rounded()` first.
 *
 * @implements CastsAttributes<Money, mixed>
 */
class MoneyCast implements CastsAttributes
{
    public function __construct(private readonly string $currencyColumn = 'currency', private readonly string $scale = '2') {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        if ($value === null) {
            return null;
        }

        return Money::of((string) $value, Currency::from($attributes[$this->currencyColumn]));
    }

    /**
     * @return array<string, string|null>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [$key => null];
        }

        if (! $value instanceof Money) {
            throw new InvalidArgumentException("The attribute {$key} must be set with a Money object.");
        }

        return [
            $key => $value->amount((int) $this->scale),
            $this->currencyColumn => $value->currency->value,
        ];
    }
}
