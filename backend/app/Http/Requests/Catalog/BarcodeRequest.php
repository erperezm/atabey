<?php

namespace App\Http\Requests\Catalog;

use App\Models\Product;
use App\Projects\CurrentProject;
use App\Rules\BarcodeValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A barcode to assign to a product (ATB-3.7), typed or sent by a scanner as text. */
class BarcodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:products.update` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => trim($this->input('code'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $product = $this->route('product');

        return [
            // Unique in the whole project: a reading must never point to two things.
            'code' => [
                'required', 'string', new BarcodeValue,
                Rule::unique('barcodes', 'code')->where('project_id', app(CurrentProject::class)->id()),
            ],
            // Empty means the base unit; otherwise a packaging of this same product.
            'packaging_id' => [
                'nullable', 'integer',
                Rule::exists('packagings', 'id')->where('product_id', $product instanceof Product ? $product->id : null),
            ],
        ];
    }
}
