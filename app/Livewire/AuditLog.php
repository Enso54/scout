<?php

namespace App\Livewire;

use App\Models\AuditLog as Log;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The audit log, newest first, 50 a page, with a filter by action (copied from Suvadi). Read-only. */
#[Title('Audit log')]
class AuditLog extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $action = '';

    public function updatedAction(): void
    {
        $this->authorize('use-scout');
        $this->resetPage();
    }

    public function paginationView(): string
    {
        return 'pagination';
    }

    public function render(): View
    {
        $this->authorize('use-scout');

        return view('livewire.audit-log', [
            'entries' => Log::query()->when($this->action !== '', fn ($q) => $q->where('action', $this->action))->orderByDesc('id')->paginate(50),
            'actions' => Log::query()->distinct()->orderBy('action')->pluck('action'),
        ]);
    }
}
