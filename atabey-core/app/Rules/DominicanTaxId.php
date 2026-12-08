<?php

namespace App\Rules;

use App\Parties\TaxId;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The number must be a valid cédula or RNC, whichever the `$typeField` of the same request says
 * (ATB-4.1). Without a known type the type's own rule reports the problem.
 */
class DominicanTaxId implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private readonly string $typeField = 'document_type') {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $type = $this->data[$this->typeField] ?? null;

        if (! is_string($type) || ! in_array($type, TaxId::types(), true)) {
            return;
        }

        if (! is_string($value) || ! TaxId::isValid($type, $value)) {
            $fail($type === TaxId::CEDULA ? 'validation.cedula' : 'validation.rnc')->translate();
        }
    }
}
