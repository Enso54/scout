@php
    use App\Support\Format;
    use App\Support\Platform;
    $google = $campaign->platform === 'google';
    $none = (object) ['spend' => 0, 'impressions' => 0, 'clicks' => 0];
    $reasons = fn ($o) => implode(', ', array_map(fn ($r) => Str::lcfirst(Format::words($r)), $o->status_reasons ?? []));
    // Google's own words for what a group or an ad is doing: "Enabled · not eligible (campaign paused)".
    $state = fn ($o) => Format::words($o->status).($o->status === 'ENABLED' && $o->effective_status ? ' · '.Str::lcfirst(Format::words($o->effective_status)) : '').($o->status === 'ENABLED' && $reasons($o) ? ' ('.$reasons($o).')' : '');
    $budget = fn ($o) => $o->daily_budget_paise ? Format::paise($o->daily_budget_paise).' a day' : ($o->lifetime_budget_paise ? Format::paise($o->lifetime_budget_paise).' in all' : null);
    $period = $dateFrom->format('j M Y').($dateFrom->eq($dateTo) ? '' : ' – '.$dateTo->format('j M Y'));
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('campaigns') }}" wire:navigate class="btn-ghost -ml-3 px-3"><x-icon name="chevron-left" />Campaigns</a>
        <x-freshness :platform="$campaign->platform" />
    </div>

    <section class="card space-y-4 p-4 lg:p-6">
        <div>
            <h2 class="text-base font-semibold [overflow-wrap:anywhere] lg:text-lg">{{ $campaign->name }}</h2>
            <div class="mt-1 font-mono text-xs text-muted-foreground">{{ $campaign->id }}</div>
        </div>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <x-campaign-status :status="$status" />
            <span class="text-muted-foreground">{{ Platform::name($campaign->platform) }} · {{ $kind->label() }}@if ($budget($campaign)) · {{ $budget($campaign) }}@endif</span>
            <span class="tnum text-muted-foreground">{{ $campaign->startsAt()?->format('j M Y, g:i a') ?? '–' }} – {{ $campaign->endsAt()?->format('j M Y, g:i a') ?? 'no end' }}</span>
        </div>
        @if ($google && $reasons($campaign))
            <p class="text-muted-foreground">Google's reasons: {{ $reasons($campaign) }}.</p>
        @endif
        @foreach ($campaign->issues ?? [] as $issue)
            <p class="text-warning">{{ $issue['error_summary'] ?? $issue['error_message'] ?? 'Meta reports an issue.' }}</p>
        @endforeach
        <div class="flex items-start gap-3 border-t border-border pt-4">
            <button type="button" role="switch" aria-checked="{{ $campaign->alwaysOn() ? 'true' : 'false' }}" aria-labelledby="always-on" wire:click="toggleAlwaysOn" wire:loading.attr="disabled" wire:target="toggleAlwaysOn"
                    class="flex h-11 w-12 shrink-0 cursor-pointer items-center md:h-9">
                <span @class(['flex h-6 w-11 items-center rounded-full border border-border p-0.5 transition-colors duration-150', 'justify-end bg-primary' => $campaign->alwaysOn(), 'bg-muted' => ! $campaign->alwaysOn()])><span class="size-4.5 rounded-full bg-foreground"></span></span>
            </button>
            <div><div id="always-on" class="font-medium">Always-on: {{ $campaign->alwaysOn() ? 'yes' : 'no' }}</div>
                <p class="text-xs text-muted-foreground">Meant to run without a break. The alert rules will use this (step 5). Only kept in Scout; nothing changes on {{ Platform::name($campaign->platform) }}.</p></div>
        </div>
    </section>

    <div class="flex flex-wrap items-end gap-3"><x-date-range :range="$range" /><p class="tnum pb-2 text-xs text-muted-foreground">{{ $period }}</p></div>

    <div class="space-y-6 transition-opacity" wire:loading.class="opacity-60">
        <section class="space-y-3">
            <h2 class="text-base font-semibold lg:text-lg">{{ $isMax ? 'Asset groups' : ($google ? 'Ad groups and ads' : 'Ad sets and ads') }}</h2>
            @if ($isMax)
                <p class="text-xs text-muted-foreground">Performance Max has no ads: Google mixes each asset group's texts, pictures and videos itself.</p>
                <ul class="card divide-y divide-border">
                    @forelse ($campaign->adSets as $set)
                        <li wire:key="set-{{ $set->id }}">@include('livewire.campaign-item', ['id' => $set->id, 'name' => $set->name, 'f' => $perAd[$set->id] ?? $none, 'open' => $openAd === $set->id, 'state' => $state($set)])</li>
                    @empty
                        <li><x-empty title="No asset groups">This campaign has none on Google.</x-empty></li>
                    @endforelse
                </ul>
            @else
            @forelse ($campaign->adSets as $set)
                @php $f = $perSet[$set->id] ?? $none; $end = $set->endsAt($campaign); @endphp
                <div class="card" wire:key="set-{{ $set->id }}">
                    <div class="space-y-1 border-b border-border p-4">
                        <div class="flex flex-wrap items-center gap-2"><h3 class="font-medium [overflow-wrap:anywhere]">{{ $set->name }}</h3>
                            <span class="badge border-border bg-muted text-muted-foreground">{{ $end?->isPast() ? 'Ended' : Format::words($set->status) }}</span></div>
                        <div class="font-mono text-xs text-muted-foreground">{{ $set->id }}</div>
                        @if ($google)
                            <div class="text-xs text-muted-foreground">{{ Format::words($set->type) }}{{ $reasons($set) ? ' · '.$reasons($set) : '' }}</div>
                        @else
                        <div class="tnum text-xs text-muted-foreground">{{ $set->start_time?->format('j M Y, g:i a') ?? '–' }} – {{ $end?->format('j M Y, g:i a') ?? 'no end' }}@if ($budget($set)) · {{ $budget($set) }}@endif · goal: {{ Format::words($set->optimization_goal) }}</div>
                        @endif
                        <div class="tnum">{{ Format::rupees($f->spend) }} spent · {{ Format::number($f->impressions) }} impressions · {{ Format::number($f->clicks) }} clicks</div>
                    </div>
                    <ul class="divide-y divide-border">
                        @forelse ($set->ads as $ad)
                            @php $f = $perAd[$ad->id] ?? $none; @endphp
                            <li wire:key="ad-{{ $ad->id }}">
                                @include('livewire.campaign-item', ['id' => $ad->id, 'name' => $ad->name, 'f' => $f, 'open' => $openAd === $ad->id, 'state' => $google
                                    ? implode(' · ', array_filter([Format::words($ad->type), $state($ad), $ad->approval_status ? Format::words($ad->approval_status) : null])) : Format::words($ad->effective_status)])
                                @foreach ($ad->issues ?? [] as $issue)
                                    <p class="px-4 pb-3 text-xs text-warning">{{ $issue['error_summary'] ?? $issue['error_message'] ?? 'Meta reports an issue.' }}</p>
                                @endforeach
                                @foreach (Arr::dot($ad->review_feedback ?? []) as $feedback)
                                    <p class="px-4 pb-3 text-xs text-destructive">{{ $google ? "Google's policy" : "Meta's review" }}: {{ is_scalar($feedback) ? trim($feedback) : '' }}</p>
                                @endforeach
                            </li>
                        @empty
                            <li class="p-4 text-muted-foreground">No ads in this {{ $google ? 'ad group' : 'ad set' }}.</li>
                        @endforelse
                    </ul>
                </div>
            @empty
                <div class="card"><x-empty :title="$google ? 'No ad groups' : 'No ad sets'">This campaign has none on {{ Platform::name($campaign->platform) }}.</x-empty></div>
            @endforelse
            @endif
        </section>

        <section class="card">
            <h2 class="border-b border-border p-4 text-base font-semibold lg:text-lg">Day by day, whole campaign</h2>
            @if ($perDay->isEmpty())
                <x-empty title="Nothing on these days">Choose other days above.</x-empty>
            @else
                <div class="max-h-[32rem] overflow-auto"><table class="w-full">
                    <thead class="sticky top-0 bg-card"><tr><th class="th">Day</th><th class="th text-right">Spend</th><th class="th text-right"><span class="sm:hidden">Impr.</span><span class="hidden sm:inline">Impressions</span></th><th class="th text-right">Clicks</th>@if ($google)<th class="th text-right"><span class="sm:hidden">Conv.</span><span class="hidden sm:inline">Conversions</span></th>@endif</tr></thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($perDay as $d)
                            <tr class="tnum"><td class="px-3 py-2 whitespace-nowrap">{{ Illuminate\Support\Carbon::parse($d->date)->format('j M Y') }}</td><td class="px-3 py-2 text-right">{{ Format::rupees($d->spend, 2) }}</td>
                                <td class="px-3 py-2 text-right">{{ Format::number($d->impressions) }}</td><td class="px-3 py-2 text-right">{{ Format::number($d->clicks) }}</td>@if ($google)<td class="px-3 py-2 text-right">{{ Format::count($d->conversions) }}</td>@endif</tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>
</div>
