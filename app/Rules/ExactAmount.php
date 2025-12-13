<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ExactAmount implements ValidationRule
{
    protected $expected;

    public function __construct($expected)
    {
        $this->expected = $expected;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ((float) $value !== (float) $this->expected) {
            $fail("The {$attribute} must be exactly {$this->expected}.");
        }
    }
}