<?php

namespace App\Rules;

use App\Catalog\BarcodeFormat;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A barcode value as {@see BarcodeFormat} accepts it (ATB-3.7). */
class BarcodeValue implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! BarcodeFormat::isValid($value)) {
            $fail('validation.barcode')->translate();
        }
    }
}
