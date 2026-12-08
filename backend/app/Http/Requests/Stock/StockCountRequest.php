<?php

namespace App\Http\Requests\Stock;

use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;

/** Applying a physical count of one warehouse (ATB-7.6): what was counted, and why it is adjusted. */
class StockCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:stock.count` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', new ExistsInProject('warehouses')],
            'reason' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.batch_id' => ['required', 'integer', new ExistsInProject('batches')],
            'lines.*.location_id' => ['required', 'integer', new ExistsInProject('locations')],
            'lines.*.counted' => ['required', 'numeric', 'min:0', 'max:999999999999.999', 'decimal:0,3'],
        ];
    }
}
