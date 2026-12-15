<?php

declare(strict_types=1);

use Laravel\Fortify\Features;

/*
 * Fortify provides the authentication back end (routes, controllers,
 * throttling). Letterbridge supplies its own Blade views; see
 * App\Providers\FortifyServiceProvider and docs/adr/0003-fortify-for-authentication.md.
 */
return [

    'guard' => 'web',

    'passwords' => 'users',

    'username' => 'email',

    'email' => 'email',

    'lowercase_usernames' => true,

    'home' => '/dashboard',

    'prefix' => '',

    'domain' => null,

    'middleware' => ['web'],

    'limiters' => [
        'login' => 'login',
    ],

    'views' => true,

    /*
     * Two-factor authentication and passkeys are on the "Later" list in
     * docs/PROGRESS.md. Profile and password updates arrive with account settings.
     */
    'features' => [
        Features::registration(),
        Features::resetPasswords(),
        Features::emailVerification(),
    ],

];
