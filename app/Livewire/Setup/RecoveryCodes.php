<?php

namespace App\Livewire\Setup;

use App\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Step 3: the recovery codes, shown on this step only, until the user ticks that they've saved them. After that they
 * show again only on the account page, after the password is typed (App\Livewire\Account\RecoveryCodes).
 */
#[Layout('layouts::setup')]
#[Title('Save your recovery codes')]
class RecoveryCodes extends SetupStep
{
    protected const STEP = 'recovery-codes';

    public bool $saved = false;

    public function finish(): void
    {
        if (! $this->onThisStep()) {
            $this->next();

            return;
        }
        $this->validate(['saved' => 'accepted'], ['saved.accepted' => "Tick the box once you've saved the codes."]);
        auth()->user()->forceFill(['recovery_codes_saved_at' => now()])->save();
        AuditLog::record('recovery_codes_saved');
        session()->forget('setup.changed_password');
        $this->next();
    }

    public function render(): View
    {
        $this->authorize('use-scout');
        $user = auth()->user()->fresh();

        return view('livewire.setup.recovery-codes', [
            'progress' => $this->progress(),
            'codes' => $user->hasTwoFactor() && $user->recovery_codes_saved_at === null ? $user->recoveryCodes() : [],
        ]);
    }
}
