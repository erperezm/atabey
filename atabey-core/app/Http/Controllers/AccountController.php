<?php

namespace App\Http\Controllers;

use App\Http\Requests\Accounting\AccountRequest;
use App\Models\Account;
use App\Models\AccountMapping;
use App\Models\ExpenseCategory;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The chart of accounts of a project (ATB-16.1). Only the project admin, who answers for the
 * books, reads and changes it (permissions `accounts.view` and `accounts.manage`).
 *
 * The accounts of the catalog keep their code and type and are never deleted, only switched off.
 * An account the admin added is deleted while it has no sub-accounts.
 */
class AccountController extends Controller
{
    /** All accounts in code order. */
    public function index(Project $project): JsonResponse
    {
        return response()->json(
            Account::query()->orderBy('code')->get()->map(fn (Account $account): array => $this->present($account))->all(),
        );
    }

    public function store(AccountRequest $request, Project $project): JsonResponse
    {
        $account = Account::query()->create($request->safe()->except('active') + ['type' => $request->accountType()]);

        return response()->json($this->present($account->refresh()), 201);
    }

    public function update(AccountRequest $request, Project $project, Account $account): JsonResponse
    {
        // An account that does a job of the books cannot be switched off: postings would have nowhere to go.
        if ($request->validated('active') === false && $this->isMapped($account)) {
            return response()->json(['message' => __('accounts.mapped')], 409);
        }
        $account->update($request->validated());

        return response()->json($this->present($account->refresh()));
    }

    public function destroy(Project $project, Account $account): Response|JsonResponse
    {
        if ($account->is_system) {
            return response()->json(['message' => __('accounts.system_protected')], 409);
        }
        if ($this->isMapped($account)) {
            return response()->json(['message' => __('accounts.mapped')], 409);
        }
        if ($account->children()->exists()) {
            return response()->json(['message' => __('accounts.has_children')], 409);
        }

        $account->delete();

        return response()->noContent();
    }

    private function isMapped(Account $account): bool
    {
        return AccountMapping::query()->where('account_id', $account->id)->exists()
            || ExpenseCategory::query()->where('account_id', $account->id)->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Account $account): array
    {
        return [
            'id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'name_en' => $account->name_en,
            'type' => $account->type->value,
            'parent_id' => $account->parent_id,
            'is_system' => $account->is_system,
            'active' => $account->active,
        ];
    }
}
