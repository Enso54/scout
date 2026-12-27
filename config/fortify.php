<?php

use App\Http\Middleware\TwoFactorChallenge;
use Laravel\Fortify\Features;

/*
 * Login with Laravel Fortify, as in Suvadi. Only the routes in routes/fortify.php exist: log in, the two-step code
 * screen and log out. No registration, no "remember me", no password reset by email (scout:user:reset instead).
 */
return [

    'guard' => 'web',

    'passwords' => 'users',

    'username' => 'email',

    'email' => 'email',

    'lowercase_usernames' => true,

    'home' => '/',

    'prefix' => '',

    'domain' => null,

    // TwoFactorChallenge: ends a stale half-finished login, and sorts the one code box into an app code or a
    // recovery code (it acts only on the /two-factor-challenge routes).
    'middleware' => ['web', TwoFactorChallenge::class],

    // Defined in FortifyServiceProvider.
    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
    ],

    'views' => true,

    'features' => [
        // Needed for the two-step login challenge. Its management routes (/user/two-factor-*) aren't registered:
        // two-step login is set up only on Scout's own first-login screens.
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]),
    ],

];
