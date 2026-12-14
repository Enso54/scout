<?php

namespace App\Livewire\Account;

use App\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Account menu → Recovery codes: view the current codes or make new ones, each only after typing the password
 * (5 tries a minute). The codes then show for RECOVERY_MINUTES, checked on the server at every render.
 */
#[Title('Recovery codes')]
class RecoveryCodes extends Component
{
    /** How long the codes stay on screen after the password was typed. */
    public const RECOVERY_MINUTES = 10;

    public string $confirmPassword = '';

    /** Set only by show() and regenerate(); the codes show only while the session says the password was just checked. */
    #[Locked]
    public bool $showCodes = false;

    public function show(): void
    {
        $this->checkPassword();
        $this->reveal();
        AuditLog::record('recovery_codes_viewed');
    }

    public function regenerate(GenerateNewRecoveryCodes $generate): void
    {
        $this->checkPassword();
        $generate(auth()->user());
        $this->reveal();
        AuditLog::record('recovery_codes_regenerated');
        session()->flash('status', 'New recovery codes made. The old ones no longer work.');
    }

    public function hide(): void
    {
        $this->authorize('use-scout');
        session()->forget('account.recovery_shown_until');
        $this->showCodes = false;
    }

    private function checkPassword(): void
    {
        $this->authorize('use-scout');
        abort_unless(auth()->user()->hasTwoFactor(), 403);
        $this->resetErrorBag();
        $password = $this->confirmPassword;
        $this->confirmPassword = '';
        $key = 'account-password:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['confirmPassword' => 'Too many tries. Please wait a minute.']);
        }
        if (! Hash::check($password, (string) auth()->user()->password)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['confirmPassword' => 'That password is not correct.']);
        }
        RateLimiter::clear($key);
    }

    private function reveal(): void
    {
        session()->put('account.recovery_shown_until', now()->addMinutes(self::RECOVERY_MINUTES)->getTimestamp());
        $this->showCodes = true;
    }

    private function confirmed(): bool
    {
        return $this->showCodes && (int) session('account.recovery_shown_until', 0) >= now()->getTimestamp();
    }

    public function render(): View
    {
        $this->authorize('use-scout');
        if ($this->showCodes && ! $this->confirmed()) {
            $this->showCodes = false;
        }
        $user = auth()->user()->fresh();

        return view('livewire.account.recovery-codes', [
            'codes' => $this->confirmed() && $user->hasTwoFactor() ? $user->recoveryCodes() : [],
        ]);
    }
}
