<?php

namespace App\Http\Requests\Receivables;

use App\Payments\PaymentMethod;
use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A collection from a customer and the credit invoices it pays (ATB-11.2). The server works out the total. */
class CustomerPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:customer_payments.create` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', new ExistsInProject('customers')],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:255'],
            'allocations' => ['required', 'array', 'min:1', 'max:100'],
            'allocations.*.sale_id' => ['required', 'integer', 'distinct', new ExistsInProject('sales')],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }
}
