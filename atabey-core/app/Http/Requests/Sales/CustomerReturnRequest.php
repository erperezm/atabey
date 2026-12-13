<?php

namespace App\Http\Requests\Sales;

use App\Payments\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The goods a customer brings back from a sale (ATB-8.4). */
class CustomerReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:sale_returns.create` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'returned_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:255'],
            // Needed only when money is handed back: the server says so when it is.
            'refund_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.sale_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:999999999999.999', 'decimal:0,3'],
        ];
    }
}
