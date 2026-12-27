@if ($paginator->hasPages())
    <nav class="flex items-center justify-between gap-2" aria-label="Pages">
        <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" @disabled($paginator->onFirstPage()) class="btn-outline">← Newer</button>
        <span class="tnum text-xs text-muted-foreground">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
        <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" @disabled(!$paginator->hasMorePages()) class="btn-outline">Older →</button>
    </nav>
@endif
