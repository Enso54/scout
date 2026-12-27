@php use App\Support\CampaignStatus; use App\Support\ChannelType; use App\Support\Format; use App\Support\Objective; use App\Support\Platform; @endphp
<div class="space-y-4">
    <x-freshness />
    <div class="flex flex-wrap items-end gap-3">
        <div><label class="label" for="status">Status</label>
            <select id="status" wire:model.live="status" class="field w-auto">
                <option value="running">Live and ending soon</option><option value="all">All</option>
                @foreach (CampaignStatus::cases() as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
            </select></div>
        <div><label class="label" for="platform">Platform</label>
            <select id="platform" wire:model.live="platform" class="field w-auto">
                <option value="">All</option>
                @foreach (Platform::ALL as $value => [$name])<option value="{{ $value }}">{{ $name }}</option>@endforeach
            </select></div>
        <div><label class="label" for="objective">Objective or type</label>
            <select id="objective" wire:model.live="objective" class="field w-auto">
                <option value="">All</option>
                <optgroup label="Meta">@foreach (Objective::cases() as $o)<option value="{{ $o->value }}">{{ $o->label() }}</option>@endforeach</optgroup>
                <optgroup label="Google">@foreach (ChannelType::cases() as $o)<option value="{{ $o->value }}">{{ $o->label() }}</option>@endforeach</optgroup>
            </select></div>
        <x-date-range :range="$range" />
    </div>
    <p class="tnum text-xs text-muted-foreground">{{ Format::number($rows->count()) }} {{ Str::plural('campaign', $rows->count()) }} · spend, impressions and clicks for {{ $dateFrom->format('j M Y') }}@if (! $dateFrom->eq($dateTo)) – {{ $dateTo->format('j M Y') }}@endif</p>

    <div class="card transition-opacity" wire:loading.class="opacity-60">
        @if ($rows->isEmpty())
            @if ($any)
                <x-empty title="No campaigns match"><button type="button" wire:click="showAll" class="btn-outline mt-2">Show all campaigns</button></x-empty>
            @else
                <x-empty title="No campaigns yet">They appear after the collector's first run (every 15 minutes).</x-empty>
            @endif
        @else
            {{-- Desktop: a table --}}
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full">
                    <thead class="border-b border-border"><tr>
                        <th class="th">Campaign</th><th class="th">Platform</th><th class="th">Status</th><th class="th">Objective or type</th><th class="th">Start</th><th class="th">End</th>
                        <th class="th text-right">Spend</th><th class="th text-right">Impressions</th><th class="th text-right">Clicks</th>
                    </tr></thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($rows as ['campaign' => $c, 'status' => $s, 'kind' => $o, 'figures' => $f])
                            <tr wire:key="row-{{ $c->id }}" class="hover:bg-muted/40">
                                <td class="td min-w-56"><a href="{{ route('campaigns.show', $c->id) }}" wire:navigate class="font-medium [overflow-wrap:anywhere] hover:underline">{{ $c->name }}</a>
                                    <div class="mt-0.5 font-mono text-xs text-muted-foreground">{{ $c->id }}</div>
                                    @if ($c->alwaysOn())<span class="badge mt-1 border-teal/60 bg-teal/10 text-teal">Always-on</span>@endif</td>
                                <td class="td">{{ Platform::name($c->platform) }}</td>
                                <td class="td"><x-campaign-status :status="$s" /></td>
                                <td class="td">{{ $o->label() }}</td>
                                <td class="td tnum whitespace-nowrap" title="{{ $c->startsAt()?->format('j M Y, g:i a') }}">{{ $c->startsAt()?->format('j M Y') ?? '–' }}</td>
                                <td class="td tnum whitespace-nowrap" title="{{ $c->endsAt()?->format('j M Y, g:i a') }}">{{ $c->endsAt()?->format('j M Y') ?? 'No end' }}</td>
                                <td class="td tnum text-right">{{ Format::rupees($f->spend) }}</td>
                                <td class="td tnum text-right">{{ Format::number($f->impressions) }}</td>
                                <td class="td tnum text-right">{{ Format::number($f->clicks) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{-- Phone and tablet: one block per campaign --}}
            <ul class="divide-y divide-border lg:hidden">
                @foreach ($rows as ['campaign' => $c, 'status' => $s, 'kind' => $o, 'figures' => $f])
                    <li wire:key="card-{{ $c->id }}"><a href="{{ route('campaigns.show', $c->id) }}" wire:navigate class="block space-y-2 p-4 hover:bg-muted/40">
                        <div class="font-medium [overflow-wrap:anywhere]">{{ $c->name }}</div>
                        <div class="font-mono text-xs text-muted-foreground">{{ $c->id }}</div>
                        <div class="flex flex-wrap items-center gap-2"><x-campaign-status :status="$s" />@if ($c->alwaysOn())<span class="badge border-teal/60 bg-teal/10 text-teal">Always-on</span>@endif
                            <span class="text-xs text-muted-foreground">{{ Platform::name($c->platform) }} · {{ $o->label() }}</span></div>
                        <div class="tnum text-xs text-muted-foreground">{{ $c->startsAt()?->format('j M Y') ?? '–' }} – {{ $c->endsAt()?->format('j M Y') ?? 'no end' }}</div>
                        <dl class="tnum grid grid-cols-3 gap-2">
                            @foreach (['Spend' => Format::rupees($f->spend), 'Impressions' => Format::number($f->impressions), 'Clicks' => Format::number($f->clicks)] as $k => $v)
                                <div><dt class="text-xs text-muted-foreground">{{ $k }}</dt><dd class="font-medium">{{ $v }}</dd></div>
                            @endforeach
                        </dl></a></li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
