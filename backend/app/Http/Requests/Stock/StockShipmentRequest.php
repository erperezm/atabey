<?php

namespace App\Http\Requests\Stock;

use App\Models\Location;
use App\Models\Warehouse;
use App\Rules\ExistsInProject;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Sending a batch to another warehouse, where it will be received later (ATB-7.8). */
class StockShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:stock.transfer` middleware decides who may.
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
            'batch_id' => ['required', 'integer', new ExistsInProject('batches')],
            'from_location_id' => ['required', 'integer', new ExistsInProject('locations')],
            'to_warehouse_id' => ['required', 'integer', new ExistsInProject('warehouses')],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999.999', 'decimal:0,3'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * The destination has to be another warehouse, and a working one.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $from = Location::query()->findOrFail($this->integer('from_location_id'));
            $to = Warehouse::query()->findOrFail($this->integer('to_warehouse_id'));
            if ($from->warehouse_id === $to->id) {
                $validator->errors()->add('to_warehouse_id', __('stock.other_warehouse'));
            } elseif (! $to->active) {
                $validator->errors()->add('to_warehouse_id', __('stock.warehouse_inactive'));
            }
        }];
    }
}
