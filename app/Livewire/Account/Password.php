<?php

namespace App\Livewire\Account;

use App\Actions\Fortify\UpdateUserPassword;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Account menu → Change password. Other devices are logged out. */
#[Title('Change password')]
class Password extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function changePassword(UpdateUserPassword $updater): void
    {
        $this->authorize('use-scout');
        $this->resetErrorBag();
        try {
            $updater->changeOwn(auth()->user(), $this->only(['current_password', 'password', 'password_confirmation']));
        } finally {
            $this->reset('current_password', 'password', 'password_confirmation');
        }
        session()->flash('status', 'Password changed. Other devices have been logged out.');
    }

    public function render(): View
    {
        $this->authorize('use-scout');

        return view('livewire.account.password');
    }
}
