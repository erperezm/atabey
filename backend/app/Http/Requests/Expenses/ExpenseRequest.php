<?php

namespace App\Http\Requests\Expenses;

use App\Expenses\ExpenseType606;
use App\Expenses\PaymentTerms;
use App\Money\Currency;
use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The data of a general expense (ATB-5.8). Used to create a draft and to change it. */
class ExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:expenses.*` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        foreach (['description', 'receipt_number', 'type_606'] as $field) {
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
            'expense_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expense_category_id' => ['required', 'integer', new ExistsInProject('expense_categories')],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99', 'decimal:0,2'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'supplier_id' => [
                Rule::requiredIf(fn () => $this->input('payment_terms') === PaymentTerms::Credit->value),
                'nullable', 'integer', new ExistsInProject('suppliers'),
            ],
            'receipt_number' => ['nullable', 'string', 'max:40'],
            'type_606' => ['nullable', 'string', Rule::in(ExpenseType606::codes())],
            'payment_terms' => ['required', Rule::enum(PaymentTerms::class)],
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
