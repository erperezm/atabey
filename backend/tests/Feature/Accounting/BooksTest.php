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

/** The journal, the ledger and the trial balance of the books (ATB-16.7). */
class BooksTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->as(ProjectRole::Admin);

        // 1 Dec: the owner puts in 1,000. 5 Dec: rent of 300 paid in cash. 20 Dec: rent of 50 by mistake, undone.
        $this->enter('2026-12-01', 'Capital', '1101', '3101', '1000.00');
        $this->enter('2026-12-05', 'Rent', '6101', '1101', '300.00');
        $mistake = $this->enter('2026-12-20', 'Rent by mistake', '6101', '1101', '50.00');
        $this->postJson($this->url("journal-entries/{$mistake}/reverse"))->assertOk();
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

    public function test_the_journal_lists_every_entry_with_its_lines_oldest_first_including_reversals(): void
    {
        $response = $this->getJson($this->url('books/journal'))->assertOk();

        $response->assertJsonPath('total', 4)
            ->assertJsonPath('data.0.description', 'Capital')
            ->assertJsonPath('data.0.source_type', 'manual')
            ->assertJsonPath('data.0.is_reversal', false)
            ->assertJsonPath('data.0.lines.0.account.code', '1101')
            ->assertJsonPath('data.0.lines.0.debit', '1000.00')
            ->assertJsonPath('data.3.is_reversal', true);
    }

    public function test_the_journal_filters_by_date_and_pages(): void
    {
        $this->getJson($this->url('books/journal?from=2026-12-02&to=2026-12-10'))->assertJsonPath('total', 1)->assertJsonPath('data.0.description', 'Rent');
        $this->getJson($this->url('books/journal?per_page=3&page=2'))->assertJsonCount(1, 'data')->assertJsonPath('total', 4);
    }

    public function test_the_ledger_runs_a_balance_from_what_the_account_had_before(): void
    {
        $this->getJson($this->url('books/ledger?account_id='.$this->account('1101')))->assertOk()
            ->assertJsonPath('opening', '0.00')
            ->assertJsonCount(4, 'rows')
            ->assertJsonPath('rows.0.balance', '1000.00')
            ->assertJsonPath('rows.1.balance', '700.00')
            ->assertJsonPath('rows.2.balance', '650.00')
            ->assertJsonPath('rows.3.balance', '700.00')
            ->assertJsonPath('debit', '1050.00')
            ->assertJsonPath('credit', '350.00')
            ->assertJsonPath('closing', '700.00');

        $this->getJson($this->url('books/ledger?account_id='.$this->account('1101').'&from=2026-12-05'))
            ->assertJsonPath('opening', '1000.00')->assertJsonCount(3, 'rows')->assertJsonPath('closing', '700.00');
    }

    public function test_the_trial_balance_balances_and_nets_out_what_was_undone(): void
    {
        $response = $this->getJson($this->url('books/trial-balance'))->assertOk();

        $response->assertJsonPath('balanced', true)
            ->assertJsonCount(3, 'rows')
            ->assertJsonPath('rows.0.account.code', '1101')
            ->assertJsonPath('rows.0.debit_balance', '700.00')
            ->assertJsonPath('rows.0.credit_balance', '0.00')
            ->assertJsonPath('rows.1.account.code', '3101')
            ->assertJsonPath('rows.1.credit_balance', '1000.00')
            ->assertJsonPath('rows.2.account.code', '6101')
            ->assertJsonPath('rows.2.debit', '350.00')
            ->assertJsonPath('rows.2.credit', '50.00')
            ->assertJsonPath('rows.2.debit_balance', '300.00')
            ->assertJsonPath('totals.debit', '1400.00')
            ->assertJsonPath('totals.credit', '1400.00')
            ->assertJsonPath('totals.debit_balance', '1000.00')
            ->assertJsonPath('totals.credit_balance', '1000.00');
    }

    public function test_a_range_starts_from_the_opening_balances(): void
    {
        $response = $this->getJson($this->url('books/trial-balance?from=2026-12-05&to=2026-12-10'))->assertOk();

        $response->assertJsonPath('balanced', true)
            ->assertJsonPath('rows.0.opening', '1000.00')
            ->assertJsonPath('rows.0.credit', '300.00')
            ->assertJsonPath('rows.0.debit_balance', '700.00')
            ->assertJsonPath('rows.1.opening', '-1000.00')
            ->assertJsonPath('rows.1.credit_balance', '1000.00');
    }

    public function test_it_checks_its_input_and_the_permission(): void
    {
        $this->getJson($this->url('books/ledger'))->assertUnprocessable()->assertJsonValidationErrors('account_id');
        $this->getJson($this->url('books/trial-balance?from=2026-12-05&to=2026-12-01'))->assertUnprocessable();
        $this->getJson($this->url('books/journal?format=csv'))->assertUnprocessable();

        $this->as(ProjectRole::Operator);
        $this->getJson($this->url('books/journal'))->assertForbidden();
        $this->getJson($this->url('books/trial-balance'))->assertForbidden();
    }

    public function test_another_project_has_its_own_books_and_cannot_read_an_account_of_this_one(): void
    {
        $account = $this->account('1101');
        $other = Project::factory()->create();
        app(Members::class)->add($other, User::query()->latest('id')->firstOrFail(), ProjectRole::Admin);

        $this->getJson("/api/projects/{$other->id}/books/journal")->assertOk()->assertJsonPath('total', 0);
        $this->getJson("/api/projects/{$other->id}/books/trial-balance")->assertOk()->assertJsonCount(0, 'rows')->assertJsonPath('balanced', true);
        $this->getJson("/api/projects/{$other->id}/books/ledger?account_id={$account}")->assertUnprocessable()->assertJsonValidationErrors('account_id');
    }

    public function test_each_book_downloads_as_excel_and_pdf_with_totals(): void
    {
        $account = $this->account('1101');
        foreach (['books/journal', "books/ledger?account_id={$account}", 'books/trial-balance'] as $path) {
            $glue = str_contains($path, '?') ? '&' : '?';
            $this->assertStringStartsWith('PK', (string) $this->get($this->url($path.$glue.'format=xlsx'))->getContent(), $path);
            $this->assertStringStartsWith('%PDF', (string) $this->get($this->url($path.$glue.'format=pdf'))->getContent(), $path);
        }

        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents((string) $file, (string) $this->get($this->url('books/trial-balance?format=xlsx'))->getContent());
        $rows = IOFactory::load((string) $file)->getActiveSheet()->toArray(null, true, false, false);
        unlink((string) $file);

        $this->assertSame('Trial balance', $rows[0][0]);
        $last = end($rows);
        $this->assertSame('Total', $last[0]);
        $this->assertEquals(1400.0, $last[2]);
    }
}
