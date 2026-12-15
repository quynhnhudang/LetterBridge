<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Length matters more than character rules, and long passphrases are easy to type.
        Password::defaults(fn (): Password => Password::min(12));
    }
}
