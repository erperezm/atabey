<?php

namespace App\Accounting;

use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\Project;
use App\Projects\CurrentProject;

/**
 * The account each role points to in the current project (ATB-16.2). Posting asks it, by role, where
 * an amount goes; it never names an account code itself.
 */
final class MappedAccounts
{
    public function __construct(private readonly CurrentProject $current) {}

    /** Points every role at the account of the standard chart, for roles with no mapping yet. */
    public function ensureDefaultsFor(Project $project): void
    {
        $this->current->runAs($project, function (): void {
            $mapped = AccountMapping::query()->pluck('role')->map(fn (AccountRole $role): string => $role->value)->all();
            foreach (AccountRole::cases() as $role) {
                $account = Account::query()->where('code', $role->defaultCode())->first();
                if ($account !== null && ! in_array($role->value, $mapped, true)) {
                    AccountMapping::query()->create(['role' => $role, 'account_id' => $account->id]);
                }
            }
        });
    }

    /** The account that does the job of the role in the current project. */
    public function for(AccountRole $role): Account
    {
        return AccountMapping::query()->where('role', $role->value)->with('account')->firstOrFail()->account;
    }
}
