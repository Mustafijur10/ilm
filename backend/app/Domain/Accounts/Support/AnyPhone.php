<?php

namespace App\Domain\Accounts\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A valid mobile number from any country. */
final class AnyPhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || PhoneNumber::normalize($value) === null) {
            $fail(__('validation.phone'));
        }
    }
}
