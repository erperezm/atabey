<?php

namespace App\Http\Requests\Catalog;

use App\Models\Packaging;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The data of a packaging (ATB-3.6): a name, how many base units it holds and an optional price. */
class PackagingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:products.update` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $product = $this->route('product');
        $packaging = $this->route('packaging');

        return [
            // Unique among the packagings of this product, ignoring case.
            'name' => [
                'required', 'string', 'max:60',
                Rule::unique('packagings', 'name')
                    ->where('product_id', $product instanceof Product ? $product->id : null)
                    ->ignore($packaging instanceof Packaging ? $packaging->id : null),
            ],
            // More than one base unit, otherwise it would not be a packaging. DECIMAL(15,3).
            'factor' => ['required', 'numeric', 'gt:1', 'max:999999999999'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
        ];
    }
}
