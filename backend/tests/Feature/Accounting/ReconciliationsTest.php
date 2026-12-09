<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use App\Stock\StockLedger;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The control reconciliations of the books against receivables, payables and stock (ATB-16.9). */
class ReconciliationsTest extends TestCase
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

    /** @return array<string, array<string, mixed>> The reconciliation rows by control. */
    private function rows(): array
    {
        $response = $this->getJson($this->url('/books/reconciliations'))->assertOk();

        $rows = [];
        foreach ($response->json('rows') as $row) {
            $rows[$row['control']] = $row;
        }

        return $rows;
    }

    public function test_a_credit_sale_is_in_the_list_and_in_the_books_so_receivables_match(): void
    {
        $customer = app(CurrentProject::class)->runAs($this->project, fn () => Customer::query()->create(['name' => 'Ana', 'preferred_channels' => [], 'credit_days' => 30]));
        $this->postJson($this->url(), $this->sale(['payment_type' => 'credit', 'customer_id' => $customer->id]))->assertCreated();

        $row = $this->rows()['receivable'];
        $this->assertSame(['436.00', '436.00', '0.00', true], [$row['subledger'], $row['books'], $row['difference'], $row['matches']]);
        $this->assertSame('0.00', $this->rows()['payable']['books']);
        $this->assertTrue($this->rows()['payable']['matches']);
    }

    public function test_a_difference_is_shown_and_the_whole_is_not_a_match(): void
    {
        $this->postJson($this->url('/journal-entries'), [
            'entry_date' => now()->toDateString(), 'description' => 'Posted by hand',
            'lines' => [['account_id' => $this->accountId('1201'), 'debit' => '100.00'], ['account_id' => $this->accountId('4202'), 'credit' => '100.00']],
        ])->assertCreated();

        $response = $this->getJson($this->url('/books/reconciliations'))->assertOk();
        $row = $this->rows()['receivable'];
        $this->assertSame(['0.00', '100.00', '100.00', false], [$row['subledger'], $row['books'], $row['difference'], $row['matches']]);
        $response->assertJsonPath('matches', false)->assertJsonPath('as_of', now()->toDateString());
    }

    public function test_only_a_member_who_can_see_the_books_reads_it(): void
    {
        $viewer = User::factory()->create();
        app(Members::class)->add($this->project, $viewer, ProjectRole::Operator);
        $this->app['auth']->forgetGuards();
        $this->actingAs($viewer, 'web')->getJson($this->url('/books/reconciliations'))->assertForbidden();
    }

    private function accountId(string $code): int
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Account::query()->where('code', $code)->firstOrFail()->id);
    }
}
