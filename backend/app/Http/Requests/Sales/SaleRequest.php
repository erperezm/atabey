<?php

namespace App\Http\Requests\Sales;

use App\Payments\PaymentMethod;
use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A sale to process (ATB-8.1, ATB-8.2): who buys, how it is paid and the lines with their batches. */
class SaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:sales.create` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('note'))) {
            $note = trim($this->input('note'));
            $this->merge(['note' => $note === '' ? null : $note]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:8', 'max:64'],
            'customer_id' => ['nullable', 'integer', new ExistsInProject('customers')],
            'warehouse_id' => ['nullable', 'integer', new ExistsInProject('warehouses')],
            'sold_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payment_type' => ['required', 'in:cash,credit'],
            // How a cash sale was paid; cash when left out.
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_id' => ['required', 'integer', new ExistsInProject('products')],
            'lines.*.packaging_id' => ['nullable', 'integer', new ExistsInProject('packagings')],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999.999', 'decimal:0,3'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'gte:0', 'max:99999999999.9999', 'decimal:0,4'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
            'lines.*.allocations' => ['nullable', 'array', 'max:50'],
            'lines.*.allocations.*.batch_id' => ['required', 'integer', new ExistsInProject('batches')],
            'lines.*.allocations.*.location_id' => ['required', 'integer', new ExistsInProject('locations')],
            'lines.*.allocations.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999.999', 'decimal:0,3'],
        ];
    }
}
