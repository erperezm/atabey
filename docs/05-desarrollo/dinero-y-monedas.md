# Money and currencies

One way to store and compute amounts, so there are no rounding errors (ATB-0.10). The code is in `backend/app/Money`.

## Column types

| Kind                   | Type                        | Migration macro                   | `Scale` constant  |
| ---------------------- | --------------------------- | --------------------------------- | ----------------- |
| Totals and balances    | `DECIMAL(15,2)`             | `$table->total('subtotal')`       | `Scale::TOTAL`    |
| Unit costs and prices  | `DECIMAL(15,4)`             | `$table->unitAmount('unit_cost')` | `Scale::UNIT`     |
| Quantities             | `DECIMAL(15,3)`             | `$table->quantity('quantity')`    | `Scale::QUANTITY` |
| Rates and percentages  | `DECIMAL(15,6)`             | `$table->rate('discount_rate')`   | `Scale::RATE`     |
| Currency of a document | `CHAR(3)` + `DECIMAL(15,6)` | `$table->documentCurrency()`      |                   |

`documentCurrency()` adds `currency` and `exchange_rate`: every document stores its currency and the rate to Dominican pesos used when it was issued (`1.000000` for documents in DOP). Old documents never change when the daily rate does.

Never use `float`, `double` or PHP floats for money.

## `Money`

Immutable value object with a `Currency` (`DOP` or `USD`), backed by `brick/math` decimals.

```php
$line  = Money::of('19.99', Currency::USD)->times('3.333');   // keeps every decimal
$total = $line->rounded();                                    // half-up to 2 decimals
$unit  = $total->dividedBy('7', Scale::UNIT);                 // half-up to 4 decimals
$total->amount();                                             // '66.63', ready for DECIMAL(15,2)
```

Rules the class enforces:

- Amounts are decimal strings (or integers). A float throws.
- Adding, subtracting or comparing two currencies throws: convert first.
- Rounding is always half-up, and only where you ask for it (`rounded()`, `dividedBy()`, conversions).
- `amount($scale)` never rounds silently: more decimals than the column keeps throws, so round first.
- Dividing by zero throws.

## Conversion

`ExchangeRate` is how many pesos one dollar costs (`DECIMAL(15,6)`, always greater than zero). The platform administrator sets it daily (ATB-2.7).

```php
$rate  = new ExchangeRate('58.750000');
$pesos = Money::of('10.00', Currency::USD)->convertTo(Currency::DOP, $rate);   // multiplies, half-up
$usd   = Money::of('1000.00', Currency::DOP)->convertTo(Currency::USD, $rate); // divides, half-up
```

## Eloquent

`MoneyCast` reads an amount column and its currency column as one `Money`:

```php
protected function casts(): array
{
    return [
        'total' => MoneyCast::class.':currency,2',
        'unit_price' => MoneyCast::class.':currency,4',
    ];
}
```

Assigning anything other than a `Money` throws. Quantities and rates stay decimal strings: use `Money::times()` with them, and `bcmath` is not needed.
