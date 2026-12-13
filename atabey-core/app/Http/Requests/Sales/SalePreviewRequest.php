<?php

namespace App\Http\Requests\Sales;

use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;

/** The lines of a sale to price without processing it (ATB-13.5). */
class SalePreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:sales.create` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lines' => ['present', 'array', 'max:200'],
            'lines.*.product_id' => ['required', 'integer', new ExistsInProject('products')],
            'lines.*.packaging_id' => ['nullable', 'integer', new ExistsInProject('packagings')],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999.999', 'decimal:0,3'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'gte:0', 'max:99999999999.9999', 'decimal:0,4'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
        ];
    }
}
