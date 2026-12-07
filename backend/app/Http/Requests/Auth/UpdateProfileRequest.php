<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What a user may change about their own profile: display name and interface language
 * (ATB-1.2). Email, roles and activation are not here on purpose.
 */
class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'language' => ['sometimes', 'required', 'string', Rule::in(config('atabey.locales'))],
        ];
    }
}
