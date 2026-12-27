<?php

use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;

/*
 * The only Fortify routes Scout uses (Fortify's own route file is turned off in FortifyServiceProvider::register()):
 * logging in, the two-step code screen and logging out. Passwords, two-step login and recovery codes change only on
 * Scout's own screens (first-login steps, account pages), which write the audit log. Fortify's /register,
 * /forgot-password, /user/password, /user/two-factor-* and /user/confirm-password routes don't exist (404).
 */
$guard = config('fortify.guard');

Route::get('/login', [AuthenticatedSessionController::class, 'create'])->middleware('guest:'.$guard)->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware(['guest:'.$guard, 'throttle:'.config('fortify.limiters.login')])->name('login.store');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth:'.$guard)->name('logout');

Route::get('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'create'])->middleware('guest:'.$guard)->name('two-factor.login');
Route::post('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'store'])
    ->middleware(['guest:'.$guard, 'throttle:'.config('fortify.limiters.two-factor')])->name('two-factor.login.store');
