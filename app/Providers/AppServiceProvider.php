<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Length matters more than character rules, and long passphrases are easy to type.
        Password::defaults(fn (): Password => Password::min(12));

        // Each invitation sends an email, so cap how many one person can send.
        RateLimiter::for('invitations', fn (Request $request): Limit => Limit::perHour(20)
            ->by((string) $request->user()?->getAuthIdentifier()));
    }
}
