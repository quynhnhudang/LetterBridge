# ADR 0003: Laravel Fortify for authentication

**Status:** Accepted, Phase 1

## Context
We need registration, login, password reset, email verification and login throttling, with server-rendered Blade views and no JavaScript framework. Authentication code is easy to get subtly wrong, so we want an officially supported implementation.

## Decision
Use Laravel Fortify as a headless authentication back end. Fortify provides the routes, controllers, throttling and password-reset and verification flows. Letterbridge provides the Blade views (`resources/views/auth`) and two small actions (`CreateNewUser`, `ResetUserPassword`). Only registration, password reset and email verification are switched on. Laravel's official starter kits use Fortify too, but their front ends are React, Vue or Livewire, which this project does not use.

## Consequences
- Security-sensitive flows come from a maintained first-party package.
- We own every line of HTML and can explain it.
- Two-factor authentication and passkeys can be switched on later in `config/fortify.php`.
- Fortify 1.45 pulls in `laravel/passkeys` as a dependency even though passkeys are switched off.
