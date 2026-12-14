<?php

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Component;

/** A menu page that is built in a later step: shows the empty state. */
abstract class Placeholder extends Component
{
    /** What the page will hold, under "Nothing here yet". */
    protected const COMING = '';

    public function render(): View
    {
        $this->authorize('use-scout');

        return view('livewire.placeholder', ['coming' => static::COMING]);
    }
}
