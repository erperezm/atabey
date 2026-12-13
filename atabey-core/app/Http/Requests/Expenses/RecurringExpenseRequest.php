<?php

namespace App\Http\Requests\Expenses;

use App\Expenses\ExpenseType606;
use App\Expenses\PaymentTerms;
use App\Money\Currency;
use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The data of a monthly expense (ATB-5.9). Used to create one and to change it. */
class RecurringExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:recurring_expenses.manage` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        foreach (['description', 'type_606'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $value === '' && $field !== 'description' ? null : $value]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'expense_category_id' => ['required', 'integer', new ExistsInProject('expense_categories')],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99', 'decimal:0,2'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'day_of_month' => ['required', 'integer', 'between:1,28'],
            'supplier_id' => [
                Rule::requiredIf(fn () => $this->input('payment_terms') === PaymentTerms::Credit->value),
                'nullable', 'integer', new ExistsInProject('suppliers'),
            ],
            'type_606' => ['nullable', 'string', Rule::in(ExpenseType606::codes())],
            'payment_terms' => ['required', Rule::enum(PaymentTerms::class)],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['supplier_id.required' => __('expenses.credit_needs_supplier')];
    }
}
