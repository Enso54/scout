<?php

use App\Livewire;
use Illuminate\Support\Facades\Route;

// Fortify: log in, the two-step code screen, log out (only these; see routes/fortify.php).
Route::middleware(config('fortify.middleware', ['web']))->group(base_path('routes/fortify.php'));

// Every page needs a login and the use-scout Gate (also checked in each component's render() and actions).
Route::middleware(['auth', 'can:use-scout'])->group(function () {
    Route::get('/', Livewire\Overview::class)->name('home');
    Route::get('/campaigns', Livewire\Campaigns::class)->name('campaigns');
    Route::get('/campaigns/{campaign}', Livewire\CampaignPage::class)->name('campaigns.show')->where('campaign', '[0-9]+');
    Route::get('/analytics', Livewire\Analytics::class)->name('analytics');
    Route::get('/alerts', Livewire\Alerts::class)->name('alerts');
    Route::get('/settings', Livewire\Settings::class)->name('settings');
    Route::get('/audit-log', Livewire\AuditLog::class)->name('audit-log');

    Route::get('/account/password', Livewire\Account\Password::class)->name('account.password');
    Route::get('/account/recovery-codes', Livewire\Account\RecoveryCodes::class)->name('account.recovery-codes');

    // First-login steps (App\Support\FirstLogin); RequireFirstLoginSetup opens only the current one.
    Route::get('/setup/password', Livewire\Setup\ChangePassword::class)->name('setup.password');
    Route::get('/setup/two-factor', Livewire\Setup\TwoFactor::class)->name('setup.two-factor');
    Route::get('/setup/recovery-codes', Livewire\Setup\RecoveryCodes::class)->name('setup.recovery-codes');
});
