<?php

namespace App\Livewire\Setup;

use App\Support\FirstLogin;
use Livewire\Component;

/**
 * One first-login step (App\Support\FirstLogin): its own page, without the sidebar or navigation.
 * RequireFirstLoginSetup sends the user to the right step page; each action checks again, in case the step was done
 * in another tab.
 */
abstract class SetupStep extends Component
{
    /** Key in FirstLogin::STEPS */
    protected const STEP = '';

    protected function onThisStep(): bool
    {
        $this->authorize('use-scout');

        return FirstLogin::step(auth()->user()->fresh()) === static::STEP;
    }

    /** To the next step, or the app when every step is done. */
    protected function next(): void
    {
        $step = FirstLogin::step(auth()->user()->fresh());
        $this->redirect(isset(FirstLogin::STEPS[$step]) ? route(FirstLogin::STEPS[$step]) : route('home'));
    }

    protected function progress(): array
    {
        return FirstLogin::progress(auth()->user(), static::STEP);
    }
}
