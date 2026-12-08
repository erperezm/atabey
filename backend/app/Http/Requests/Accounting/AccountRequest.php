<?php

namespace App\Http\Requests\Accounting;

use App\Accounting\AccountType;
use App\Models\Account;
use App\Projects\CurrentProject;
use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The data of an account (ATB-16.1). A new account is a sub-account of one of the catalog (its code
 * starts with the parent's and it takes the parent's type) or a top-level one whose first digit says
 * its type. Accounts of the catalog keep their code and type; only names and the switch can change.
 */
class AccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:accounts.manage` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        foreach (['code', 'name', 'name_en'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $value === '' && $field === 'name_en' ? null : $value]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $account = $this->route('account');
        $isNew = ! $account instanceof Account;

        return [
            'code' => [
                $isNew ? 'required' : 'prohibited', 'regex:/^[1-6]\d{3,9}$/',
                Rule::unique('accounts', 'code')->where('project_id', app(CurrentProject::class)->id()),
            ],
            'name' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'parent_id' => [$isNew ? 'nullable' : 'prohibited', 'integer', new ExistsInProject('accounts')],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $code = $this->input('code');
            $parentId = $this->input('parent_id');
            if ($this->route('account') instanceof Account || ! is_string($code) || $validator->errors()->has('code')) {
                return;
            }

            // A sub-account continues the code of its parent, so the chart reads as a tree.
            if (is_int($parentId)) {
                $parent = Account::query()->find($parentId);
                if ($parent !== null && (! str_starts_with($code, $parent->code) || $code === $parent->code)) {
                    $validator->errors()->add('code', __('accounts.code_under_parent', ['code' => $parent->code]));
                }
            }
        }];
    }

    /** The type the new account has: its parent's, or the one its first digit stands for. */
    public function accountType(): AccountType
    {
        $parentId = $this->validated('parent_id');
        if (is_int($parentId)) {
            return Account::query()->findOrFail($parentId)->type;
        }

        return AccountType::fromCode((string) $this->validated('code')) ?? AccountType::Asset;
    }
}
