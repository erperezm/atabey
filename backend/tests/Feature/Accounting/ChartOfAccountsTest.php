<?php

namespace Tests\Feature\Accounting;

use App\Accounting\AccountType;
use App\Accounting\DefaultChart;
use App\Models\Account;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The chart of accounts: the catalog from the start, who may see it, sub-accounts, isolation (ATB-16.1). */
class ChartOfAccountsTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
    }

    private function as(ProjectRole $role): static
    {
        $user = User::factory()->create();
        app(Members::class)->add($this->project, $user, $role);
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function url(string $suffix = ''): string
    {
        return "/api/projects/{$this->project->id}/accounts{$suffix}";
    }

    private function account(string $code): Account
    {
        return app(CurrentProject::class)->runAs($this->project, fn () => Account::query()->where('code', $code)->firstOrFail());
    }

    public function test_a_new_project_starts_with_the_standard_chart(): void
    {
        $accounts = $this->as(ProjectRole::Admin)->getJson($this->url())->assertOk()->json();

        $this->assertCount(42, $accounts);
        $this->assertSame('1101', $accounts[0]['code']);
        $this->assertSame('Efectivo en caja', $accounts[0]['name']);
        $this->assertSame('Cash on hand', $accounts[0]['name_en']);
        $codes = array_column($accounts, 'code');
        $sorted = $codes;
        sort($sorted);
        $this->assertSame($sorted, $codes);
        foreach ($accounts as $account) {
            $this->assertTrue($account['is_system'] && $account['active'], $account['code']);
        }
    }

    public function test_the_type_of_each_account_follows_the_first_digit_of_its_code(): void
    {
        $expected = ['1' => 'asset', '2' => 'liability', '3' => 'equity', '4' => 'income', '5' => 'cost', '6' => 'expense'];
        foreach (app(CurrentProject::class)->runAs($this->project, fn () => Account::query()->get()) as $account) {
            $this->assertSame($expected[$account->code[0]], $account->type->value, $account->code);
        }
        $this->assertNull(AccountType::fromCode('9001'));
    }

    public function test_the_catalog_is_only_given_to_a_project_without_accounts(): void
    {
        app(DefaultChart::class)->ensureFor($this->project);

        $this->assertSame(42, app(CurrentProject::class)->runAs($this->project, fn () => Account::query()->count()));
    }

    public function test_only_the_admin_reads_or_changes_the_chart(): void
    {
        $this->as(ProjectRole::Operator)->getJson($this->url())->assertForbidden();
        $this->as(ProjectRole::Viewer)->postJson($this->url(), ['code' => '110301', 'name' => 'X'])->assertForbidden();
        $this->as(ProjectRole::Operator)->patchJson($this->url("/{$this->account('1101')->id}"), ['name' => 'X'])->assertForbidden();
    }

    public function test_the_admin_adds_a_sub_account_that_takes_the_type_of_its_parent(): void
    {
        $bank = $this->account('1103');
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url(), ['code' => '110301', 'name' => ' Banco Popular RD$ ', 'parent_id' => $bank->id])
            ->assertCreated()
            ->assertJsonPath('name', 'Banco Popular RD$')
            ->assertJsonPath('type', 'asset')
            ->assertJsonPath('parent_id', $bank->id)
            ->assertJsonPath('is_system', false)
            ->assertJsonPath('active', true);
    }

    public function test_the_code_of_a_sub_account_continues_the_code_of_its_parent(): void
    {
        $bank = $this->account('1103');
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url(), ['code' => '120001', 'name' => 'X', 'parent_id' => $bank->id])->assertJsonValidationErrors('code');
        $this->postJson($this->url(), ['code' => '1103', 'name' => 'X', 'parent_id' => $bank->id])->assertJsonValidationErrors('code');
    }

    public function test_a_top_level_account_takes_its_type_from_the_first_digit_of_its_code(): void
    {
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url(), ['code' => '2304', 'name' => 'Leasing por pagar'])->assertCreated()->assertJsonPath('type', 'liability');
    }

    public function test_the_code_is_valid_and_unique_in_the_project_only(): void
    {
        $other = Project::factory()->create();
        app(CurrentProject::class)->runAs($other, fn () => Account::query()->create(['code' => '2304', 'name' => 'Elsewhere', 'type' => AccountType::Liability]));
        $this->as(ProjectRole::Admin);

        $this->postJson($this->url(), ['code' => '1101', 'name' => 'Repeated'])->assertJsonValidationErrors('code');
        $this->postJson($this->url(), ['code' => '9001', 'name' => 'Bad digit'])->assertJsonValidationErrors('code');
        $this->postJson($this->url(), ['code' => 'ab', 'name' => 'Letters'])->assertJsonValidationErrors('code');
        $this->postJson($this->url(), ['code' => '2304', 'name' => ''])->assertJsonValidationErrors('name');
        $this->postJson($this->url(), ['code' => '2304', 'name' => 'Mine'])->assertCreated();
    }

    public function test_an_account_can_be_renamed_and_switched_off_but_never_change_code(): void
    {
        $rent = $this->account('6110');
        $this->as(ProjectRole::Admin);

        $this->patchJson($this->url("/{$rent->id}"), ['name' => 'Alquiler del local', 'name_en' => '', 'active' => false])
            ->assertOk()->assertJsonPath('name', 'Alquiler del local')->assertJsonPath('name_en', null)->assertJsonPath('active', false);
        $this->patchJson($this->url("/{$rent->id}"), ['name' => 'X', 'code' => '1999'])->assertJsonValidationErrors('code');
    }

    public function test_an_account_of_the_catalog_is_not_deleted_but_one_the_admin_added_is(): void
    {
        $bank = $this->account('1103');
        $this->as(ProjectRole::Admin);
        $id = $this->postJson($this->url(), ['code' => '110301', 'name' => 'Banco', 'parent_id' => $bank->id])->json('id');

        $this->deleteJson($this->url("/{$bank->id}"))->assertStatus(409)
            ->assertJsonPath('message', 'This account is part of the standard chart. You can rename it or switch it off, but not delete it.');
        $this->deleteJson($this->url("/{$id}"))->assertNoContent();
    }

    public function test_an_account_with_sub_accounts_is_not_deleted(): void
    {
        $this->as(ProjectRole::Admin);
        $parent = $this->postJson($this->url(), ['code' => '2304', 'name' => 'Leasing'])->json('id');
        $this->postJson($this->url(), ['code' => '230401', 'name' => 'Leasing auto', 'parent_id' => $parent])->assertCreated();

        $this->deleteJson($this->url("/{$parent}"))->assertStatus(409)
            ->assertJsonPath('message', 'This account has sub-accounts. Delete or move them first.');
    }

    public function test_an_account_of_another_project_cannot_be_reached(): void
    {
        $other = Project::factory()->create();
        $foreign = app(CurrentProject::class)->runAs($other, fn () => Account::query()->where('code', '1101')->firstOrFail());
        $this->as(ProjectRole::Admin);

        $this->patchJson($this->url("/{$foreign->id}"), ['name' => 'Mine'])->assertNotFound();
        $this->postJson($this->url(), ['code' => '110101', 'name' => 'X', 'parent_id' => $foreign->id])->assertJsonValidationErrors('parent_id');
    }

    public function test_every_endpoint_is_closed_to_outsiders(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/accounts');
        $this->assertProjectIsolated('POST', '/api/projects/{project}/accounts', ['code' => '2304', 'name' => 'X']);
    }
}
