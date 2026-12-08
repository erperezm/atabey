<?php

namespace App\Http\Requests\Expenses;

use App\Models\ExpenseCategory;
use App\Projects\CurrentProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        ];
    }
}
