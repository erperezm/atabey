<?php

namespace App\Http\Requests\Reports;

use App\Export\TableExporter;
use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Narrows the inventory valuation to one warehouse or one product (ATB-12.2). */
class InventoryValuationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:reports.view` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['sometimes', 'nullable', 'integer', new ExistsInProject('warehouses')],
            'product_id' => ['sometimes', 'nullable', 'integer', new ExistsInProject('products')],
            'format' => ['sometimes', 'nullable', Rule::in(TableExporter::FORMATS)],
        ];
    }
}
