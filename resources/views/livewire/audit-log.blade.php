<div class="space-y-3">
    <div class="flex flex-wrap items-end gap-3">
        <div><label class="label" for="action">Show</label>
            <select id="action" wire:model.live="action" class="field w-auto"><option value="">Everything</option>
                @foreach ($actions as $a)<option value="{{ $a }}">{{ App\Models\AuditLog::ACTIONS[$a] ?? str_replace('_', ' ', $a) }}</option>@endforeach</select></div>
        <p class="pb-2 text-xs text-muted-foreground">Newest first. Entries can't be edited or deleted.</p>
    </div>
    <div class="card overflow-x-auto" wire:loading.class="opacity-60">
        <table class="w-full">
            <thead class="border-b border-border"><tr><th class="th">When</th><th class="th">Who</th><th class="th">What</th><th class="th">Details</th><th class="th">IP</th></tr></thead>
            <tbody class="divide-y divide-border">
                @forelse ($entries as $e)
                    <tr>
                        <td class="td tnum whitespace-nowrap text-muted-foreground" title="{{ $e->created_at->format('j M Y, g:i:s a') }}">{{ $e->created_at->format('j M Y, g:i a') }}</td>
                        <td class="td whitespace-nowrap">{{ $e->user_name }}</td>
                        <td class="td whitespace-nowrap">{{ $e->label() }}</td>
                        <td class="td min-w-48 max-w-md break-all text-xs text-muted-foreground">
                            @foreach ((array) $e->data as $k => $v)<span class="mr-3 inline-block"><span>{{ str_replace('_', ' ', $k) }}:</span> <span class="font-mono">{{ is_scalar($v) ? $v : json_encode($v) }}</span></span>@endforeach
                        </td>
                        <td class="td whitespace-nowrap font-mono text-xs text-muted-foreground">{{ $e->ip }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="td py-10 text-center text-muted-foreground">Nothing logged yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $entries->links() }}
</div>
