{{-- Loading: grey shapes while the page fetches its figures (App\Livewire\DataPage). --}}
<div class="space-y-6" role="status" aria-busy="true">
    <span class="sr-only">Loading…</span>
    <div class="h-4 w-40 animate-pulse rounded-sm bg-muted"></div>
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @for ($i = 0; $i < 4; $i++)<div class="card p-4"><div class="h-8 w-24 max-w-full animate-pulse rounded-sm bg-muted"></div><div class="mt-2 h-3 w-16 animate-pulse rounded-sm bg-muted"></div></div>@endfor
    </div>
    <div class="card space-y-4 p-4">
        @for ($i = 0; $i < 6; $i++)<div class="h-5 animate-pulse rounded-sm bg-muted"></div>@endfor
    </div>
</div>
