<?php

namespace App\Domains\Invoicing\Rules;

use App\Domains\Invoicing\Support\IssueDateWindow;
use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class WithinIssueDateWindow implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // An invalid date is reported by the "date" rule.
        if (! is_string($value) || strtotime($value) === false) {
            return;
        }

        if (! IssueDateWindow::contains(new DateTimeImmutable($value))) {
            $fail(Str::ucfirst(IssueDateWindow::requirement()));
        }
    }
}
