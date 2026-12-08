<?php

namespace App\Http\Requests\Shrinkage;

use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;

/** Writing off goods as shrinkage (ATB-7.4): which batch, where, how much and why. */
class ShrinkageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:stock.shrink` middleware decides who may.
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
            'location_id' => ['required', 'integer', new ExistsInProject('locations')],
            'shrinkage_reason_id' => ['required', 'integer', new ExistsInProject('shrinkage_reasons')],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999.999', 'decimal:0,3'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
