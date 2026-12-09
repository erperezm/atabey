<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The income statement and the balance sheet (ATB-16.8). */
class StatementsTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->as(ProjectRole::Admin);

        // 1 Dec: capital 1,000. 5 Dec: a sale of 400 in cash, with a cost of 150 taken from the stock.
        // 6 Dec: rent of 100. 20 Dec: rent of 50 by mistake, undone. 2 Jan: another sale of 60.
        $this->enter('2026-12-01', 'Capital', '1101', '3101', '1000.00');
        $this->enter('2026-12-05', 'Sale', '1101', '4101', '400.00');
        $this->enter('2026-12-05', 'Cost of sale', '5101', '1101', '150.00');
        $this->enter('2026-12-06', 'Rent', '6101', '1101', '100.00');
        $mistake = $this->enter('2026-12-20', 'Rent by mistake', '6101', '1101', '50.00');
        $this->postJson($this->url("journal-entries/{$mistake}/reverse"))->assertOk();
        $this->enter('2027-01-02', 'Sale', '1101', '4101', '60.00');
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $suffix): string
    {
        return "/api/projects/{$this->project->id}/{$suffix}";
    }

    private function account(string $code): int
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Account::query()->where('code', $code)->firstOrFail()->id);
    }

    /** Posts a manual entry (debit account, credit account, amount) and returns its id. */
    private function enter(string $date, string $description, string $debit, string $credit, string $amount): int
    {
        return (int) $this->postJson($this->url('journal-entries'), [
            'entry_date' => $date, 'description' => $description,
            'lines' => [['account_id' => $this->account($debit), 'debit' => $amount], ['account_id' => $this->account($credit), 'credit' => $amount]],
        ])->assertCreated()->json('id');
    }

    public function test_the_income_statement_works_out_gross_and_net_profit_without_what_was_undone(): void
    {
        $this->getJson($this->url('books/income-statement?from=2026-12-01&to=2026-12-31'))->assertOk()
            ->assertJsonPath('sections.income.0.account.code', '4101')
            ->assertJsonPath('sections.income.0.amount', '400.00')
            ->assertJsonPath('sections.cost.0.amount', '150.00')
            ->assertJsonPath('sections.expense.0.account.code', '6101')
            ->assertJsonPath('sections.expense.0.amount', '100.00')
            ->assertJsonPath('totals.income', '400.00')
            ->assertJsonPath('totals.cost', '150.00')
            ->assertJsonPath('totals.gross_profit', '250.00')
            ->assertJsonPath('totals.expense', '100.00')
            ->assertJsonPath('totals.net_profit', '150.00');
    }

    public function test_the_income_statement_takes_only_the_range_and_shows_a_loss_as_negative(): void
    {
        $this->getJson($this->url('books/income-statement?from=2027-01-01'))
            ->assertJsonPath('totals.net_profit', '60.00');
        $this->getJson($this->url('books/income-statement?from=2026-12-06&to=2026-12-10'))
            ->assertJsonPath('totals.income', '0.00')
            ->assertJsonPath('totals.net_profit', '-100.00');
    }

    public function test_the_balance_sheet_balances_with_the_result_inside_the_equity(): void
    {
        $this->getJson($this->url('books/balance-sheet?to=2026-12-31'))->assertOk()
            ->assertJsonPath('balanced', true)
            ->assertJsonPath('sections.asset.0.account.code', '1101')
            ->assertJsonPath('sections.asset.0.amount', '1150.00')
            ->assertJsonPath('sections.equity.0.amount', '1000.00')
            ->assertJsonPath('totals.assets', '1150.00')
            ->assertJsonPath('totals.liabilities', '0.00')
            ->assertJsonPath('totals.result', '150.00')
            ->assertJsonPath('totals.equity', '1150.00')
            ->assertJsonPath('totals.liabilities_equity', '1150.00');
    }

    public function test_the_balance_sheet_is_as_of_a_date_and_everything_without_one(): void
    {
        $this->getJson($this->url('books/balance-sheet?to=2026-12-01'))
            ->assertJsonPath('totals.assets', '1000.00')->assertJsonPath('totals.result', '0.00')->assertJsonPath('balanced', true);
        $this->getJson($this->url('books/balance-sheet'))
            ->assertJsonPath('totals.assets', '1210.00')->assertJsonPath('totals.result', '210.00')->assertJsonPath('balanced', true);
    }

    public function test_it_checks_the_permission_and_downloads_both_statements(): void
    {
        foreach (['income-statement', 'balance-sheet'] as $path) {
            $this->assertStringStartsWith('PK', (string) $this->get($this->url("books/{$path}?format=xlsx"))->getContent(), $path);
            $this->assertStringStartsWith('%PDF', (string) $this->get($this->url("books/{$path}?format=pdf"))->getContent(), $path);
        }

        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents((string) $file, (string) $this->get($this->url('books/income-statement?format=xlsx'))->getContent());
        $rows = IOFactory::load((string) $file)->getActiveSheet()->toArray(null, true, false, false);
        unlink((string) $file);
        $this->assertSame('Income statement', $rows[0][0]);
        $last = end($rows);
        $this->assertSame('Net profit', $last[0]);
        $this->assertEquals(210.0, $last[1]);

        $this->as(ProjectRole::Operator);
        $this->getJson($this->url('books/income-statement'))->assertForbidden();
        $this->getJson($this->url('books/balance-sheet'))->assertForbidden();
    }
}
