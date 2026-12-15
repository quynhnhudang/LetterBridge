<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Letterbridge\Domain\Extraction\InvalidValue;
use Letterbridge\Domain\Extraction\Money;

/**
 * An amount the domain's Money can read, such as "$1,234.56" or "87.12".
 */
final class MoneyAmount implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            Money::parse(is_string($value) ? $value : '');
        } catch (InvalidValue) {
            $fail(__('Enter an amount like 1,234.56, with no minus sign.'));
        }
    }
}
