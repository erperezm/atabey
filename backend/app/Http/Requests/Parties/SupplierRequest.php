<?php

namespace App\Http\Requests\Parties;

use App\Models\Supplier;
use App\Money\Currency;
use App\Parties\TaxId;
use App\Projects\CurrentProject;
use App\Rules\DominicanTaxId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The data of a supplier (ATB-4.1). */
class SupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:suppliers.*` middleware decides who may.
    }

    /** "001-0000000-9" and "00100000009" are the same number: keep digits only, once. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('document_number'))) {
            $this->merge(['document_number' => TaxId::normalize($this->input('document_number'))]);
        }

        foreach (['name', 'contact_name', 'phone', 'email'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $supplier = $this->route('supplier');

        return [
            'document_type' => ['required', Rule::in(TaxId::types())],
            'document_number' => [
                'required', 'string', new DominicanTaxId,
                Rule::unique('suppliers', 'document_number')
                    ->where('project_id', app(CurrentProject::class)->id())
                    ->ignore($supplier instanceof Supplier ? $supplier->id : null),
            ],
            'name' => ['required', 'string', 'max:160'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:160'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'credit_days' => ['required', 'integer', 'min:0', 'max:365'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
