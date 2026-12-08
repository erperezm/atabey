<?php

namespace App\Http\Controllers;

use App\Accounting\AccountRole;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\Project;
use App\Rules\ExistsInProject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Which account does each job of the books (ATB-16.2). Only the project admin reads and changes it
 * (permissions `accounts.view` and `accounts.manage`). A role takes only an active account of the
 * right type, so the books keep making sense whatever the accountant chooses.
 */
class AccountMappingController extends Controller
{
    /** Every role in the order of the enum, with the account it points to. */
    public function index(Project $project): JsonResponse
    {
        $mapped = AccountMapping::query()->get()->keyBy(fn (AccountMapping $mapping): string => $mapping->role->value);

        return response()->json(array_map(
            fn (AccountRole $role): array => $this->present($role, $mapped[$role->value]->account_id ?? null),
            AccountRole::cases(),
        ));
    }

    public function update(Request $request, Project $project, AccountRole $role): JsonResponse
    {
        $data = $request->validate(['account_id' => ['required', 'integer', new ExistsInProject('accounts')]]);
        $account = Account::query()->findOrFail($data['account_id']);
        abort_unless($account->active, 422, __('accounts.mapping_inactive'));
        abort_unless($account->type === $role->type(), 422, __('accounts.mapping_type', ['type' => $role->type()->value]));

        AccountMapping::query()->updateOrCreate(['role' => $role->value], ['account_id' => $account->id]);

        return response()->json($this->present($role, $account->id));
    }

    /**
     * @return array{role: string, operation: string, type: string, account_id: int|null}
     */
    private function present(AccountRole $role, ?int $accountId): array
    {
        return [
            'role' => $role->value,
            'operation' => $role->operation(),
            'type' => $role->type()->value,
            'account_id' => $accountId,
        ];
    }
}
