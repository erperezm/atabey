<?php

namespace App\Http\Requests\Purchasing;

/**
 * A corrected purchase (ATB-9.5): the same data as a draft, all of it, plus the reason for the
 * correction. The lines sent replace the ones the purchase had (a line with an `id` is kept).
 */
class PurchaseCorrectionRequest extends PurchaseRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + ['reason' => ['required', 'string', 'min:3', 'max:255']];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }
}
