<?php

namespace App\Rules;

use App\Parties\DominicanPhone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The value must be a Dominican phone number, or an international one typed with its `+` (ATB-4.2). */
class PhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! DominicanPhone::isValid($value)) {
            $fail('validation.phone')->translate();
        }
    }
}
