<?php

namespace App\Http\Requests\Expenses;

use App\Accounting\AccountType;
use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Projects\CurrentProject;
use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The data of an expense category (ATB-5.8): a name unique in the project. */
class ExpenseCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:expense_categories.*` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $category = $this->route('expenseCategory');

        return [
            'name' => [
                'required', 'string', 'max:80',
                Rule::unique('expense_categories', 'name')
                    ->where('project_id', app(CurrentProject::class)->id())
                    ->ignore($category instanceof ExpenseCategory ? $category->id : null),
            ],
            // The expense account it posts to (ATB-16.3); empty means general expenses.
            'account_id' => ['sometimes', 'nullable', 'integer', new ExistsInProject('accounts')],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $id = $this->input('account_id');
            if (! is_int($id) || $validator->errors()->has('account_id')) {
                return;
            }
            $account = Account::query()->find($id);
            if ($account !== null && ($account->type !== AccountType::Expense || ! $account->active)) {
                $validator->errors()->add('account_id', __('expenses.category_account'));
            }
        }];
    }
}
