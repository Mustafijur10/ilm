<?php

namespace App\Domain\Accounts\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Contact details are shared only after a shortlist, so they may not sit in free text. */
final class WithoutContact implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $latin = strtr((string) $value, array_combine(mb_str_split('০১২৩৪৫৬৭৮৯'), range('0', '9')));

        if (preg_match('/(?:\d[\s().-]*){9,}|\S+@\S+\.\S+|https?:|www\./iu', $latin)) {
            $fail(__('validation.no_contact'));
        }
    }
}
