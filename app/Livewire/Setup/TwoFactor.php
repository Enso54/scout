<?php

namespace App\Livewire\Setup;

use App\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/** Step 2: set up the authenticator app (QR code or setup key, then a 6-digit code to confirm). */
#[Layout('layouts::setup')]
#[Title('Set up the authenticator app')]
class TwoFactor extends SetupStep
{
    protected const STEP = 'two-factor';

    public string $code = '';

    public function mount(EnableTwoFactorAuthentication $enable): void
    {
        // Creates the key once and keeps it, so a code already scanned still works when the user comes back.
        if ($this->onThisStep() && auth()->user()->two_factor_secret === null) {
            $enable(auth()->user());
        }
    }

    public function confirm(ConfirmTwoFactorAuthentication $confirm): void
    {
        if (! $this->onThisStep()) {
            $this->next();

            return;
        }
        $this->resetErrorBag();
        $code = preg_replace('/\D+/', '', $this->code);
        $this->code = '';
        try {
            $confirm(auth()->user(), $code);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Enter the 6-digit code the app shows now.']);
        }
        AuditLog::record('two_factor_enabled');
        $this->next();
    }

    public function render(): View
    {
        $this->authorize('use-scout');
        $user = auth()->user()->fresh();

        return view('livewire.setup.two-factor', [
            'user' => $user,
            'progress' => $this->progress(),
            // For people who can't scan the QR code. Only while setting up.
            'setupKey' => $user->two_factor_secret && ! $user->two_factor_confirmed_at ? decrypt($user->two_factor_secret) : '',
        ]);
    }
}
