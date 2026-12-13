<?php

namespace App\Http\Requests\Parties;

use App\Models\Customer;
use App\Parties\DominicanPhone;
use App\Parties\TaxId;
use App\Projects\CurrentProject;
use App\Rules\DominicanTaxId;
use App\Rules\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The data of a customer (ATB-4.2). */
class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:customers.*` middleware decides who may.
    }

    /** Tidies what was typed once, so the rules and the database see the same value. */
    protected function prepareForValidation(): void
    {
        foreach (['name', 'email', 'telegram', 'document_type'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $value === '' && $field !== 'name' ? null : $value]);
            }
        }

        if (is_string($this->input('document_number'))) {
            $digits = TaxId::normalize($this->input('document_number'));
            $this->merge(['document_number' => $digits === '' ? null : $digits]);
        }

        // A valid phone is stored as +1809…; an invalid one is left as typed so the rule names it.
        foreach (['phone', 'whatsapp'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $this->merge([$field => trim($value) === '' ? null : (DominicanPhone::normalize($value) ?? $value)]);
            }
        }

        if (is_array($this->input('preferred_channels'))) {
            $this->merge(['preferred_channels' => array_values(array_unique($this->input('preferred_channels')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            // Both or neither: a number needs its kind to be checked, and a kind needs its number.
            'document_type' => ['nullable', 'required_with:document_number', Rule::in(TaxId::types())],
            'document_number' => [
                'nullable', 'required_with:document_type', 'string', new DominicanTaxId,
                Rule::unique('customers', 'document_number')
                    ->where('project_id', app(CurrentProject::class)->id())
                    ->ignore($customer instanceof Customer ? $customer->id : null),
            ],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', new PhoneNumber],
            'whatsapp' => ['nullable', 'string', new PhoneNumber],
            'telegram' => ['nullable', 'string', 'max:64'],
            'preferred_channels' => ['sometimes', 'array', 'max:'.count(Customer::CHANNELS)],
            'preferred_channels.*' => ['string', Rule::in(Customer::CHANNELS)],
            'credit_days' => ['required', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99', 'decimal:0,2'],
            // Overdue days that suspend credit; null turns the suspension off for this customer.
            'suspend_after_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:365'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * What is saved: without a choice, no channel is preferred.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validated();
        $data['preferred_channels'] ??= [];

        return $data;
    }
}
