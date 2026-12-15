<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Vault\DocumentVault;
use App\Vault\SodiumDocumentVault;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Resolved only when something needs the vault, so a missing key does not
        // break unrelated pages, but any upload or download fails loudly.
        $this->app->singleton(DocumentVault::class, function (): DocumentVault {
            $key = config('letterbridge.vault.key');

            return SodiumDocumentVault::fromBase64(
                is_string($key) ? $key : null,
                config()->string('letterbridge.vault.path'),
            );
        });
    }

    public function boot(): void
    {
        // Length matters more than character rules, and long passphrases are easy to type.
        Password::defaults(fn (): Password => Password::min(12));

        // Each invitation sends an email, so cap how many one person can send.
        RateLimiter::for('invitations', fn (Request $request): Limit => Limit::perHour(20)
            ->by((string) $request->user()?->getAuthIdentifier()));

        RateLimiter::for('uploads', fn (Request $request): Limit => Limit::perHour(30)
            ->by((string) $request->user()?->getAuthIdentifier()));

        // Per token, not per person, so one runaway script does not block the others.
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by('token:'.self::tokenKey($request)));
    }

    /** The current token's ID; the route requires a token, so the IP is only a fallback. */
    private static function tokenKey(Request $request): string
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        return $token instanceof PersonalAccessToken ? (string) $token->getKey() : (string) $request->ip();
    }
}
