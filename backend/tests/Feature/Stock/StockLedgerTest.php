<?php

namespace Tests\Feature\Stock;

use App\Models\Project;
use App\Projects\CurrentProject;
use App\Stock\ExpiredBatchException;
use App\Stock\InsufficientStockException;
use App\Stock\MovementType;
use App\Stock\StockBalance;
use App\Stock\StockLedger;
use App\Stock\StockMovement;
use Closure;
use InvalidArgumentException;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The ledger: every change of stock is a movement, balances never go below zero (ATB-7.2). */
class StockLedgerTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private StockLedger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->ledger = app(StockLedger::class);
    }

    /**
     * Runs the callback as if a request of the project were being served.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function inProject(Closure $callback): mixed
    {
        return app(CurrentProject::class)->runAs($this->project, $callback);
    }

    public function test_a_receipt_adds_to_the_location_and_is_recorded(): void
    {
        $batch = $this->batch($this->project, $this->product($this->project));
        $location = $this->generalLocation($this->project);

        $movement = $this->inProject(fn () => $this->ledger->receive($batch, $location, '12.5', userId: null, note: 'First'));

        $this->assertSame(MovementType::Receipt, $movement->type);
        $this->assertSame('12.500', $movement->quantity);
        $this->assertSame('12.500', $movement->balance_after);
        $this->assertSame('12.500', $this->inProject(fn () => $this->ledger->balance($batch, $location)));
        $this->assertSame('First', $movement->note);
    }

    public function test_an_issue_takes_away_and_keeps_the_running_balance(): void
    {
        $batch = $this->batch($this->project, $this->product($this->project));
        $location = $this->generalLocation($this->project);

        $this->inProject(function () use ($batch, $location): void {
            $this->ledger->receive($batch, $location, '10');
            $this->ledger->issue($batch, $location, '3.25');
        });

        $movements = $this->inProject(fn () => StockMovement::query()->orderBy('id')->get());
        $this->assertSame(['10.000', '-3.250'], $movements->pluck('quantity')->all());
        $this->assertSame(['10.000', '6.750'], $movements->pluck('balance_after')->all());
        $this->assertSame('6.750', $this->inProject(fn () => $this->ledger->balance($batch, $location)));
    }

    public function test_the_last_unit_cannot_be_sold_twice(): void
    {
        $batch = $this->batch($this->project, $this->product($this->project));
        $location = $this->generalLocation($this->project);
        $this->inProject(fn () => $this->ledger->receive($batch, $location, '1'));
        $this->inProject(fn () => $this->ledger->issue($batch, $location, '1'));

        try {
            $this->inProject(fn () => $this->ledger->issue($batch, $location, '1'));
            $this->fail('The second sale must be refused.');
        } catch (InsufficientStockException $e) {
            $this->assertSame('0.000', $e->available);
            $this->assertSame('1.000', $e->requested);
        }

        // The refused sale left nothing behind.
        $this->assertSame(2, $this->inProject(fn () => StockMovement::query()->count()));
        $this->assertSame('0.000', $this->inProject(fn () => $this->ledger->balance($batch, $location)));
    }

    public function test_stock_is_kept_per_batch_and_location(): void
    {
        $product = $this->product($this->project);
        $first = $this->batch($this->project, $product, number: 'A');
        $second = $this->batch($this->project, $product, number: 'B');
        $general = $this->generalLocation($this->project);
        $annex = $this->inProject(fn () => $this->warehouseNamed($this->project, 'Annex')->locations()->first());

        $this->inProject(function () use ($first, $second, $general, $annex): void {
            $this->ledger->receive($first, $general, '5');
            $this->ledger->receive($first, $annex, '2');
            $this->ledger->receive($second, $general, '1');
        });

        $this->assertSame('5.000', $this->inProject(fn () => $this->ledger->balance($first, $general)));
        $this->assertSame('2.000', $this->inProject(fn () => $this->ledger->balance($first, $annex)));
        $this->assertSame('1.000', $this->inProject(fn () => $this->ledger->balance($second, $general)));
        $this->assertSame('0.000', $this->inProject(fn () => $this->ledger->balance($second, $annex)));
        $this->assertSame(3, $this->inProject(fn () => StockBalance::query()->count()));
    }

    public function test_quantities_must_be_more_than_zero_and_signs_must_fit(): void
    {
        $batch = $this->batch($this->project, $this->product($this->project));
        $location = $this->generalLocation($this->project);

        foreach (['0', '-1'] as $bad) {
            $this->assertThrowsInvalid(fn () => $this->ledger->receive($batch, $location, $bad));
            $this->assertThrowsInvalid(fn () => $this->ledger->issue($batch, $location, $bad));
        }
        $this->assertThrowsInvalid(fn () => $this->ledger->move($batch, $location, MovementType::Shrinkage, '0'));
    }

    /** @param  Closure(): mixed  $callback */
    private function assertThrowsInvalid(Closure $callback): void
    {
        try {
            $this->inProject($callback);
            $this->fail('Expected an InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_other_kinds_of_movement_are_signed_by_the_caller(): void
    {
        $batch = $this->batch($this->project, $this->product($this->project));
        $location = $this->generalLocation($this->project);

        $this->inProject(function () use ($batch, $location): void {
            $this->ledger->receive($batch, $location, '10');
            $this->ledger->move($batch, $location, MovementType::Shrinkage, '-4');
            $this->ledger->move($batch, $location, MovementType::Adjustment, '1.5');
        });

        $this->assertSame('7.500', $this->inProject(fn () => $this->ledger->balance($batch, $location)));
        $this->expectException(InsufficientStockException::class);
        $this->inProject(fn () => $this->ledger->move($batch, $location, MovementType::TransferOut, '-8'));
    }

    public function test_new_stock_only_goes_to_active_places(): void
    {
        $batch = $this->batch($this->project, $this->product($this->project));
        $location = $this->generalLocation($this->project);
        $annex = $this->inProject(fn () => $this->warehouseNamed($this->project, 'Annex'));
        $annexGeneral = $this->inProject(fn () => $annex->locations()->first());

        $this->inProject(fn () => $location->forceFill(['active' => false])->save());
        $this->assertThrowsInvalid(fn () => $this->ledger->receive($batch, $location->refresh(), '1'));

        $this->inProject(fn () => $annex->forceFill(['active' => false])->save());
        $this->assertThrowsInvalid(fn () => $this->ledger->receive($batch, $annexGeneral->refresh(), '1'));
    }

    public function test_it_knows_whether_a_place_holds_stock(): void
    {
        $batch = $this->batch($this->project, $this->product($this->project));
        $general = $this->generalLocation($this->project);
        $annex = $this->inProject(fn () => $this->warehouseNamed($this->project, 'Annex'));

        $this->inProject(function () use ($batch, $general, $annex): void {
            $this->assertFalse($this->ledger->holdsStock(locationId: $general->id));
            $this->ledger->receive($batch, $general, '1');
            $this->assertTrue($this->ledger->holdsStock(locationId: $general->id));
            $this->assertTrue($this->ledger->holdsStock(warehouseId: $general->warehouse_id));
            $this->assertFalse($this->ledger->holdsStock(warehouseId: $annex->id));
            $this->ledger->issue($batch, $general, '1');
            $this->assertFalse($this->ledger->holdsStock(warehouseId: $general->warehouse_id));
        });
    }

    public function test_a_batch_past_its_expiry_date_cannot_be_issued_but_can_still_be_written_off(): void
    {
        $batch = $this->batch($this->project, $this->product($this->project), now()->subDay()->toDateString());
        $location = $this->generalLocation($this->project);
        $this->inProject(fn () => $this->ledger->receive($batch, $location, '10'));

        $this->expectException(ExpiredBatchException::class);
        try {
            $this->inProject(fn () => $this->ledger->issue($batch, $location, '1'));
        } finally {
            $this->assertSame('10.000', $this->inProject(fn () => $this->ledger->balance($batch, $location)));
            $this->inProject(fn () => $this->ledger->move($batch, $location, MovementType::Shrinkage, '-10'));
            $this->assertSame('0.000', $this->inProject(fn () => $this->ledger->balance($batch, $location)));
        }
    }

    public function test_a_batch_that_expires_today_can_still_be_issued(): void
    {
        $batch = $this->batch($this->project, $this->product($this->project), now()->toDateString());
        $location = $this->generalLocation($this->project);
        $this->inProject(fn () => $this->ledger->receive($batch, $location, '10'));

        $this->inProject(fn () => $this->ledger->issue($batch, $location, '1'));

        $this->assertSame('9.000', $this->inProject(fn () => $this->ledger->balance($batch, $location)));
    }
}
