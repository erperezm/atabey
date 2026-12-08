<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What the product list accepts to search, filter, sort and page (ATB-3.4). All is optional. */
class ProductListRequest extends FormRequest
{
    /** Columns the list can be sorted by. */
    public const SORTS = ['code', 'name', 'category'];

    public function authorize(): bool
    {
        return true; // The route's `can:products.view` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'category_id' => ['sometimes', 'nullable', 'integer'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'sort' => ['sometimes', Rule::in(self::SORTS)],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            // Also send each product's packagings, for screens that sell by the box (ATB-13.12).
            'with_packagings' => ['sometimes', 'boolean'],
        ];
    }
}
