<?php

namespace App\Http\Requests\Sales;

/**
 * A corrected sale (ATB-9.5): the same data as a new one, without a key (the sale already has
 * its own), and the reason for the correction.
 */
class SaleCorrectionRequest extends SaleRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['idempotency_key']);

        return $rules + ['reason' => ['required', 'string', 'min:3', 'max:255']];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }
}
