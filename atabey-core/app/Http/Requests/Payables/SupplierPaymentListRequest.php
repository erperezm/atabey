<?php

namespace App\Http\Requests\Payables;

use Illuminate\Foundation\Http\FormRequest;

/** What the supplier payments list accepts to filter and page (ATB-10.2). All is optional. */
class SupplierPaymentListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:supplier_payments.view` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['sometimes', 'nullable', 'integer'],
            'voided' => ['sometimes', 'boolean'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
