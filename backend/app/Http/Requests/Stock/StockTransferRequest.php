<?php

namespace App\Http\Requests\Stock;

use App\Models\Location;
use App\Rules\ExistsInProject;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Moving a batch from one location to another inside a warehouse (ATB-7.3). */
class StockTransferRequest extends FormRequest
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
            'to_location_id' => ['required', 'integer', 'different:from_location_id', new ExistsInProject('locations')],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999.999', 'decimal:0,3'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Both places must be in the same warehouse: moving between warehouses is a transfer with
     * goods in transit (ATB-7.8).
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
            $to = Location::query()->findOrFail($this->integer('to_location_id'));
            if ($from->warehouse_id !== $to->warehouse_id) {
                $validator->errors()->add('to_location_id', __('stock.same_warehouse'));
            }
        }];
    }
}
