<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The reason that has to come with every void (ATB-9.1): nothing is voided without saying why. */
class VoidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:` middleware decides who may void.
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
        return ['reason' => ['required', 'string', 'min:3', 'max:255']];
    }
}
