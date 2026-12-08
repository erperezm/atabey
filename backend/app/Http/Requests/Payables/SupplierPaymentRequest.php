<?php

namespace App\Http\Requests\Payables;

use App\Money\Currency;
use App\Payments\PaymentMethod;
use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A payment to a supplier and where it goes (ATB-10.2). The server works out the totals. */
class SupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:supplier_payments.create` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', new ExistsInProject('suppliers')],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:60'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'note' => ['nullable', 'string', 'max:255'],
            'allocations' => ['required', 'array', 'min:1', 'max:100'],
            'allocations.*.payable_id' => ['required', 'integer', 'distinct', new ExistsInProject('payables')],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }
}
