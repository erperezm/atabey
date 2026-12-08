<?php

namespace App\Http\Requests\Purchasing;

use App\Purchasing\PurchaseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What the purchase list accepts to search, filter and page (ATB-5.1). All is optional. */
class PurchaseListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:purchases.view` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', Rule::enum(PurchaseStatus::class)],
            'supplier_id' => ['sometimes', 'nullable', 'integer'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
