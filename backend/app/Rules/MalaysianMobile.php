<?php

namespace App\Rules;

use App\Support\Phone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A Malaysian mobile number in any common way of writing it (see App\Support\Phone::normalize). */
class MalaysianMobile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || Phone::normalize($value) === null) {
            $fail('Enter a Malaysian mobile number, e.g. +60 12-345 6789.');
        }
    }
}
