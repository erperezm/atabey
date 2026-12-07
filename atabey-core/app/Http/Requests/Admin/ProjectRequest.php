<?php

namespace App\Http\Requests\Admin;

use App\Money\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Data the platform admin enters when creating or editing a project (ATB-2.1). The same rules
 * serve both; on edit only the fields sent are validated and changed.
 */
class ProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // `platform.admin` middleware already let only the platform admin in.
    }

    /** Tax ids are typed with dashes or spaces (101-00000-1): keep the digits only. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('tax_id'))) {
            $this->merge(['tax_id' => preg_replace('/\D/', '', $this->input('tax_id')) ?: null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            // RNC has 9 digits, a cédula 11.
            'tax_id' => ['nullable', 'string', 'regex:/^(\d{9}|\d{11})$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'base_currency' => [$required, Rule::enum(Currency::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['tax_id.regex' => __('validation.tax_id')];
    }
}
