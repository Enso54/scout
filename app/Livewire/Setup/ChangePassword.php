<?php

namespace App\Livewire\Setup;

use App\Actions\Fortify\UpdateUserPassword;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/** Step 1: replace the temporary password from scout:user:create or scout:user:reset. */
#[Layout('layouts::setup')]
#[Title('Choose your password')]
class ChangePassword extends SetupStep
{
    protected const STEP = 'password';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function save(UpdateUserPassword $updater): void
    {
        if (! $this->onThisStep()) {
            $this->next();

            return;
        }
        $this->resetErrorBag();
        try {
            $updater->changeOwn(auth()->user(), $this->only(['current_password', 'password', 'password_confirmation']));
        } finally {
            $this->reset('current_password', 'password', 'password_confirmation');
        }
        // Keeps the step count ("Step 2 of 3") for the rest of this login.
        session()->put('setup.changed_password', true);
        $this->next();
    }

    public function render(): View
    {
        $this->authorize('use-scout');

        return view('livewire.setup.change-password', ['progress' => $this->progress()]);
    }
}
