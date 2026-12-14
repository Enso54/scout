<?php

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Placeholder home page for the skeleton (step 1). The dashboard replaces it in step 6.
 */
#[Title('Scout')]
class Home extends Component
{
    public function render(): View
    {
        return view('livewire.home');
    }
}
