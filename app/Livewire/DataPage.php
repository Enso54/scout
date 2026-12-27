<?php

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Lazy;
use Livewire\Component;
use PDOException;

/**
 * A page of collected figures, with the four states of docs/design.md: loading (the skeleton, while the page fetches
 * its figures), empty (in each view), error (a red notice with Retry) and refreshing (the page dims).
 * It reads Scout's own tables only, never Meta.
 */
#[Lazy]
abstract class DataPage extends Component
{
    /** The page's view. */
    protected const VIEW = '';

    /** What the view needs. */
    abstract protected function data(): array;

    public function placeholder(): View
    {
        return view('livewire.skeleton');
    }

    /** Every filter change checks the Gate, before anything else runs. */
    public function updating(): void
    {
        $this->authorize('use-scout');
    }

    public function render(): View
    {
        $this->authorize('use-scout');
        try {
            // Everything is fetched here, so a failed query shows the error state instead of a broken page.
            $data = $this->data();
        } catch (PDOException $e) {
            Log::error('Could not load '.static::class.': '.$e->getMessage());

            return view('livewire.load-error');
        }

        return view(static::VIEW, $data);
    }
}
