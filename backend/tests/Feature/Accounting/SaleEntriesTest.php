<?php

namespace Tests\Feature\Accounting;

use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockLedger;
use Brick\Math\BigDecimal;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The books follow sales and collections: balanced entries, corrections and voids (ATB-16.3, ATB-16.5). */
class SaleEntriesTest extends TestCase
{
    use BuildsStock;
    use RefreshesDatabase;

    private Project $project;

    private Product $product;

    private Product $exempt;

    private int $keyCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['itbis_rate' => '18', 'prices_include_itbis' => false]);
        $general = $this->generalLocation($this->project);
        $this->product = $this->product($this->project);
        $this->exempt = $this->product($this->project, 'ORG-001');
        app(CurrentProject::class)->runAs($this->project, function (): void {
            $this->product->update(['sale_price' => '100.0000']);
            $this->exempt->update(['sale_price' => '50.0000', 'itbis_applies' => false]);
        });
        foreach ([$this->product, $this->exempt] as $product) {
            $batch = $this->batch($this->project, $product, now()->addMonths(6)->toDateString(), 'B-'.$product->code);
            app(CurrentProject::class)->runAs($this->project, function () use ($batch, $general): void {
                $batch->update(['unit_cost' => '10.0000']);
                app(StockLedger::class)->receive($batch, $general, '100');
            });
        }
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, ProjectRole::Admin);
        $this->actingAs($user, 'web');
    }

    private function url(string $path = '/sales'): string
    {
        return "/api/projects/{$this->project->id}{$path}";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sale(array $overrides = []): array
    {
        return array_merge([
            'idempotency_key' => 'key-'.++$this->keyCounter.'-abcdefgh',
            'payment_type' => 'cash',
            'lines' => [['product_id' => $this->product->id, 'quantity' => '2'], ['product_id' => $this->exempt->id, 'quantity' => '4']],
        ], $overrides);
    }

    /**
     * Net balance (debit less credit) of every account the books touched, by account code.
     *
     * @return array<string, string>
     */
    private function books(): array
    {
        return app(CurrentProject::class)->runAs($this->project, function (): array {
            $net = [];
            foreach (JournalLine::query()->with('account')->get() as $line) {
                $code = $line->account->code;
                $net[$code] = ($net[$code] ?? BigDecimal::zero())->plus($line->debit)->minus($line->credit);
            }
            ksort($net);

            $books = [];
            foreach ($net as $code => $amount) {
                if (! $amount->isZero()) {
                    $books[$code] = (string) $amount->toScale(2);
                }
            }

            return $books;
        });
    }

    private function entryCount(): int
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => JournalEntry::query()->count());
    }

    public function test_a_cash_sale_posts_the_balanced_entry_of_the_proposal(): void
    {
        // 2 x 100 taxable (+18%) and 4 x 50 exempt; cost 6 x 10.
        $this->postJson($this->url(), $this->sale())->assertCreated()->assertJsonPath('total', '436.00');

        $this->assertSame([
            '1101' => '436.00', // cash in the till
            '1301' => '-60.00', // inventory out
            '2201' => '-36.00', // ITBIS charged
            '4101' => '-200.00', // taxable sales
            '4102' => '-200.00', // exempt sales
            '5101' => '60.00', // cost of goods sold
        ], $this->books());
    }

    public function test_a_card_sale_lands_in_the_bank_and_a_credit_sale_in_receivable(): void
    {
        $this->postJson($this->url(), $this->sale(['payment_method' => 'card']))->assertCreated();
        $this->assertSame('436.00', ($this->books()['1103'] ?? null));

        $customer = app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->create(['name' => 'Ana', 'preferred_channels' => [], 'credit_days' => 30]));
        $this->postJson($this->url(), $this->sale(['payment_type' => 'credit', 'customer_id' => $customer->id]))->assertCreated();
        $this->assertSame('436.00', ($this->books()['1201'] ?? null));
    }

    public function test_a_collection_moves_money_from_receivable_to_the_bank(): void
    {
        $customer = app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->create(['name' => 'Ana', 'preferred_channels' => [], 'credit_days' => 30]));
        $id = $this->postJson($this->url(), $this->sale(['payment_type' => 'credit', 'customer_id' => $customer->id]))->json('id');

        $payment = $this->postJson($this->url('/customer-payments'), [
            'customer_id' => $customer->id, 'paid_on' => now()->toDateString(), 'method' => 'transfer',
            'allocations' => [['sale_id' => $id, 'amount' => '100.00']],
        ])->assertCreated()->json('id');

        $books = $this->books();
        $this->assertSame('336.00', ($books['1201'] ?? null));
        $this->assertSame('100.00', ($books['1103'] ?? null));

        $this->postJson($this->url("/customer-payments/{$payment}/void"), ['reason' => 'Bounced'])->assertOk();
        $books = $this->books();
        $this->assertSame('436.00', ($books['1201'] ?? null));
        $this->assertArrayNotHasKey('1103', $books);
    }

    public function test_voiding_a_sale_reverses_its_entry_and_leaves_the_history(): void
    {
        $id = $this->postJson($this->url(), $this->sale())->json('id');
        $this->assertSame(1, $this->entryCount());

        $this->postJson($this->url("/sales/{$id}/void"), ['reason' => 'Wrong customer'])->assertOk();

        $this->assertSame([], $this->books());
        $this->assertSame(2, $this->entryCount());
    }

    public function test_correcting_a_sale_replaces_what_it_posted(): void
    {
        $id = $this->postJson($this->url(), $this->sale())->json('id');

        $this->putJson($this->url("/sales/{$id}/correct"), $this->sale([
            'lines' => [['product_id' => $this->product->id, 'quantity' => '1']], 'reason' => 'Only one was sold',
        ]))->assertOk();

        $this->assertSame([
            '1101' => '118.00', '1301' => '-10.00', '2201' => '-18.00', '4101' => '-100.00', '5101' => '10.00',
        ], $this->books());
        $this->assertSame(3, $this->entryCount()); // the first, its reversal, the new one
    }

    public function test_every_entry_balances(): void
    {
        $this->postJson($this->url(), $this->sale())->assertCreated();
        $this->postJson($this->url(), $this->sale(['payment_method' => 'transfer']))->assertCreated();

        $sums = app(CurrentProject::class)->runAs($this->project, fn () => JournalLine::query()->selectRaw('journal_entry_id, SUM(debit) as d, SUM(credit) as c')->groupBy('journal_entry_id')->get());
        $this->assertCount(2, $sums);
        foreach ($sums as $sum) {
            $this->assertSame((string) $sum->getAttribute('d'), (string) $sum->getAttribute('c'));
        }
    }
}
