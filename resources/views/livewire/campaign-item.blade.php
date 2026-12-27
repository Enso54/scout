{{-- An ad, or a Performance Max asset group, that opens to its days. Needs $id, $name, $state, $f, $open, $adDays, $columns. --}}
<button type="button" wire:click="toggleAd('{{ $id }}')" aria-expanded="{{ $open ? 'true' : 'false' }}" class="flex w-full cursor-pointer items-start gap-3 p-4 text-left hover:bg-muted/40">
    <span class="min-w-0 flex-1 space-y-1 lg:flex lg:items-start lg:justify-between lg:gap-6 lg:space-y-0">
        <span class="block min-w-0 space-y-1">
            <span class="block font-medium [overflow-wrap:anywhere]">{{ $name }}</span>
            <span class="block text-xs text-muted-foreground"><span class="font-mono">{{ $id }}</span> · {{ $state }}</span>
        </span>
        <span class="tnum block shrink-0 text-muted-foreground lg:text-right"><span class="text-foreground">{{ App\Support\Format::rupees($f->spend) }}</span> · {{ App\Support\Format::number($f->impressions) }} impressions · {{ App\Support\Format::number($f->clicks) }} clicks</span>
    </span>
    <x-icon name="chevron-down" @class(['size-4 shrink-0 text-muted-foreground transition-transform', 'rotate-180' => $open]) />
    <span class="sr-only">Show each day</span>
</button>
@if ($open)
    <div class="overflow-x-auto border-t border-border bg-background/40">
        @if ($adDays->isEmpty())
            <p class="p-4 text-muted-foreground">Nothing ran on these days.</p>
        @else
            <table class="w-full"><thead><tr><th class="th">Day</th>
                @foreach ($columns as $h => $_)<th class="th text-right">{{ $h }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-border">
                    @foreach ($adDays as $d)
                        <tr class="tnum"><td class="px-3 py-2 whitespace-nowrap">{{ Illuminate\Support\Carbon::parse($d->date)->format('j M Y') }}</td>
                            @foreach ($columns as $value)<td class="px-3 py-2 text-right">{{ $value($d) }}</td>@endforeach</tr>
                    @endforeach
                </tbody></table>
        @endif
    </div>
@endif
