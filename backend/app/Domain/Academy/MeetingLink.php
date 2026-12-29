<?php

namespace App\Domain\Academy;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Families open these links, so only the two services that ILM uses are allowed. */
final class MeetingLink implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('~^https://(meet\.google\.com|([a-z0-9-]+\.)*zoom\.us)/\S+$~i', $value)) {
            $fail(__('validation.meeting_link'));
        }
    }
}
