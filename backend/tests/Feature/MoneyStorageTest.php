<?php

namespace Tests\Feature;

use App\Money\Currency;
use App\Money\Money;
use Brick\Math\Exception\RoundingNecessaryException;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\Concerns\RefreshesDatabase;
use Tests\Support\MoneyDocument;
use Tests\TestCase;

/**
 * The column macros and the cast, against the real MariaDB (ATB-0.10).
 */
class MoneyStorageTest extends TestCase
{
    use RefreshesDatabase;

    public function test_the_macros_create_the_agreed_column_types(): void
    {
        $columns = collect(Schema::getColumns('money_documents'))->keyBy('name');

        $this->assertSame('decimal(15,2)', $columns['total']['type']);
        $this->assertSame('decimal(15,4)', $columns['unit_price']['type']);
        $this->assertSame('decimal(15,3)', $columns['quantity']['type']);
        $this->assertSame('decimal(15,6)', $columns['discount_rate']['type']);
        $this->assertSame('decimal(15,6)', $columns['exchange_rate']['type']);
        $this->assertSame('char(3)', $columns['currency']['type']);
    }

    public function test_a_document_stores_its_currency_and_the_rate_used(): void
    {
        $document = MoneyDocument::query()->create([
            'total' => Money::of('587.56', Currency::DOP),
            'unit_price' => Money::of('58.7500', Currency::DOP),
            'quantity' => '10.500',
            'exchange_rate' => '58.750000',
            'discount_rate' => '0.050000',
        ]);

        $fresh = MoneyDocument::query()->findOrFail($document->id);

        $this->assertSame('DOP', $fresh->currency);
        $this->assertSame('58.750000', $fresh->exchange_rate);
        $this->assertSame('10.500', $fresh->quantity);
        $this->assertTrue($fresh->total->equals(Money::of('587.56', Currency::DOP)));
        $this->assertSame('587.56', $fresh->total->amount());
        $this->assertSame('58.7500', $fresh->unit_price->amount(4));
    }

    public function test_the_cast_returns_money_in_the_stored_currency(): void
    {
        $document = MoneyDocument::query()->create([
            'total' => Money::of('10.00', Currency::USD),
            'unit_price' => Money::of('1.2500', Currency::USD),
            'quantity' => '8.000',
            'exchange_rate' => '58.750000',
            'discount_rate' => '0',
        ]);

        $total = MoneyDocument::query()->findOrFail($document->id)->total;

        $this->assertSame(Currency::USD, $total->currency);
    }

    public function test_saving_more_decimals_than_the_column_keeps_is_refused(): void
    {
        $this->expectException(RoundingNecessaryException::class);

        MoneyDocument::query()->create([
            'total' => Money::of('10.005', Currency::DOP),
            'unit_price' => Money::of('1', Currency::DOP),
            'quantity' => '1',
            'exchange_rate' => '1',
            'discount_rate' => '0',
        ]);
    }

    public function test_only_money_objects_can_be_assigned(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $document = new MoneyDocument;
        $document->setAttribute('total', '10.00');
    }

    public function test_the_stored_value_does_not_drift_through_float_conversion(): void
    {
        $document = MoneyDocument::query()->create([
            'total' => Money::of('0.30', Currency::DOP),
            'unit_price' => Money::of('0.1000', Currency::DOP),
            'quantity' => '3',
            'exchange_rate' => '1',
            'discount_rate' => '0',
        ]);

        $fresh = MoneyDocument::query()->findOrFail($document->id);
        $sum = $fresh->unit_price->times($fresh->quantity)->rounded();

        $this->assertTrue($sum->equals($fresh->total));
    }
}
