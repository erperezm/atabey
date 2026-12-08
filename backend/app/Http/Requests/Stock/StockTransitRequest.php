<?php

namespace App\Http\Requests\Stock;

use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;

/** Receiving goods in transit, or calling them back: where in the warehouse they are put (ATB-7.8). */
class StockTransitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:stock.transfer` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Empty means the general location of that warehouse.
            'location_id' => ['nullable', 'integer', new ExistsInProject('locations')],
        ];
    }
}
