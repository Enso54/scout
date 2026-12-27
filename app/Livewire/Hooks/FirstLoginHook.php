<?php

namespace App\Livewire\Hooks;

use App\Livewire\Setup\SetupStep;
use App\Support\FirstLogin;
use Livewire\ComponentHook;

/**
 * Livewire's side of RequireFirstLoginSetup (copied from Suvadi): while the user has a first-login step to do, an
 * action on any other screen (a page left open in another tab, say) doesn't run; the browser goes to the current step
 * instead. Registered in AppServiceProvider::register(), before Livewire boots its hooks.
 */
class FirstLoginHook extends ComponentHook
{
    private bool $blocked = false;

    /** Runs on every Livewire request after the first render. */
    public function hydrate(...$params): void
    {
        $user = auth()->user();
        if (! $user || $this->component instanceof SetupStep) {
            return;
        }
        $step = FirstLogin::step($user);
        if ($step !== null) {
            $this->blocked = true;
            $this->component->redirect(route(FirstLogin::STEPS[$step]));
        }
    }

    public function call($method, $params, $returnEarly): void
    {
        if ($this->blocked) {
            $returnEarly();
        }
    }
}
