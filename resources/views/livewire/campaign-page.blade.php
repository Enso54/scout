@php
    use App\Support\Format;
    use App\Support\Platform;
    $none = (object) ['spend' => 0, 'impressions' => 0, 'clicks' => 0, 'results' => 0];
    $budget = fn ($o) => $o->daily_budget_paise ? Format::paise($o->daily_budget_paise).' a day' : ($o->lifetime_budget_paise ? Format::paise($o->lifetime_budget_paise).' in all' : null);
    $period = $dateFrom->format('j M Y').($dateFrom->eq($dateTo) ? '' : ' – '.$dateTo->format('j M Y'));
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('campaigns') }}" wire:navigate class="btn-ghost -ml-3 px-3"><x-icon name="chevron-left" />Campaigns</a>
        <x-freshness />
    </div>

    <section class="card space-y-4 p-4 lg:p-6">
        <div>
            <h2 class="text-base font-semibold [overflow-wrap:anywhere] lg:text-lg">{{ $campaign->name }}</h2>
            <div class="mt-1 font-mono text-xs text-muted-foreground">{{ $campaign->id }}</div>
        </div>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <x-campaign-status :status="$status" />
            <span class="text-muted-foreground">{{ Platform::name($campaign->platform) }} · {{ $objective->label() }}@if ($budget($campaign)) · {{ $budget($campaign) }}@endif</span>
            <span class="tnum text-muted-foreground">{{ $campaign->startsAt()?->format('j M Y, g:i a') ?? '–' }} – {{ $campaign->endsAt()?->format('j M Y, g:i a') ?? 'no end' }}</span>
        </div>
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
            <h2 class="text-base font-semibold lg:text-lg">Ad sets and ads</h2>
            @forelse ($campaign->adSets as $set)
                @php $f = $perSet[$set->id] ?? $none; $end = $set->endsAt($campaign); @endphp
                <div class="card" wire:key="set-{{ $set->id }}">
                    <div class="space-y-1 border-b border-border p-4">
                        <div class="flex flex-wrap items-center gap-2"><h3 class="font-medium [overflow-wrap:anywhere]">{{ $set->name }}</h3>
                            <span class="badge border-border bg-muted text-muted-foreground">{{ $end?->isPast() ? 'Ended' : Format::words($set->status) }}</span></div>
                        <div class="font-mono text-xs text-muted-foreground">{{ $set->id }}</div>
                        <div class="tnum text-xs text-muted-foreground">{{ $set->start_time?->format('j M Y, g:i a') ?? '–' }} – {{ $end?->format('j M Y, g:i a') ?? 'no end' }}@if ($budget($set)) · {{ $budget($set) }}@endif · goal: {{ Format::words($set->optimization_goal) }}</div>
                        <div class="tnum">{{ Format::rupees($f->spend) }} spent · {{ Format::number($f->impressions) }} impressions · {{ Format::number($f->clicks) }} clicks</div>
                    </div>
                    <ul class="divide-y divide-border">
                        @forelse ($set->ads as $ad)
                            @php $f = $perAd[$ad->id] ?? $none; $open = $openAd === $ad->id; @endphp
                            <li wire:key="ad-{{ $ad->id }}">
                                <button type="button" wire:click="toggleAd('{{ $ad->id }}')" aria-expanded="{{ $open ? 'true' : 'false' }}" class="flex w-full cursor-pointer items-start gap-3 p-4 text-left hover:bg-muted/40">
                                    <span class="min-w-0 flex-1 space-y-1 lg:flex lg:items-start lg:justify-between lg:gap-6 lg:space-y-0">
                                        <span class="block min-w-0 space-y-1">
                                            <span class="block font-medium [overflow-wrap:anywhere]">{{ $ad->name }}</span>
                                            <span class="block text-xs text-muted-foreground"><span class="font-mono">{{ $ad->id }}</span> · {{ Format::words($ad->effective_status) }}</span>
                                        </span>
                                        <span class="tnum block shrink-0 text-muted-foreground lg:text-right"><span class="text-foreground">{{ Format::rupees($f->spend) }}</span> · {{ Format::number($f->impressions) }} impressions · {{ Format::number($f->clicks) }} clicks</span>
                                    </span>
                                    <x-icon name="chevron-down" @class(['size-4 shrink-0 text-muted-foreground transition-transform', 'rotate-180' => $open]) />
                                    <span class="sr-only">Show each day</span>
                                </button>
                                @foreach ($ad->issues ?? [] as $issue)
                                    <p class="px-4 pb-3 text-xs text-warning">{{ $issue['error_summary'] ?? $issue['error_message'] ?? 'Meta reports an issue.' }}</p>
                                @endforeach
                                @foreach (Arr::dot($ad->review_feedback ?? []) as $feedback)
                                    <p class="px-4 pb-3 text-xs text-destructive">Meta's review: {{ is_scalar($feedback) ? trim($feedback) : '' }}</p>
                                @endforeach
                                @if ($open)
                                    <div class="overflow-x-auto border-t border-border bg-background/40">
                                        @if ($adDays->isEmpty())
                                            <p class="p-4 text-muted-foreground">This ad didn't run on these days.</p>
                                        @else
                                            <table class="w-full"><thead><tr><th class="th">Day</th>
                                                @foreach (['Spend', 'Impressions', 'Reach', 'Frequency', 'Clicks', 'CTR', 'CPC', 'CPM', $objective->resultLabel()] as $i => $h)@continue($i === 8 && $h === 'Reach')<th class="th text-right">{{ $h }}</th>@endforeach</tr></thead>
                                                <tbody class="divide-y divide-border">
                                                    @foreach ($adDays as $d)
                                                        <tr class="tnum"><td class="px-3 py-2 whitespace-nowrap">{{ Illuminate\Support\Carbon::parse($d->date)->format('j M Y') }}</td>
                                                            @foreach ([Format::rupees($d->spend, 2), Format::number($d->impressions), Format::number($d->reach), Format::number($d->frequency, 2), Format::number($d->clicks), Format::percent($d->ctr === null ? null : (float) $d->ctr, 2), Format::rupees($d->cpc, 2), Format::rupees($d->cpm, 2)] as $v)<td class="px-3 py-2 text-right">{{ $v }}</td>@endforeach
                                                            @if ($objective->resultLabel() !== 'Reach')<td class="px-3 py-2 text-right">{{ Format::number($d->results) }}</td>@endif</tr>
                                                    @endforeach
                                                </tbody></table>
                                        @endif
                                    </div>
                                @endif
                            </li>
                        @empty
                            <li class="p-4 text-muted-foreground">No ads in this ad set.</li>
                        @endforelse
                    </ul>
                </div>
            @empty
                <div class="card"><x-empty title="No ad sets">This campaign has none on {{ Platform::name($campaign->platform) }}.</x-empty></div>
            @endforelse
        </section>

        <section class="card">
            <h2 class="border-b border-border p-4 text-base font-semibold lg:text-lg">Day by day, whole campaign</h2>
            @if ($perDay->isEmpty())
                <x-empty title="Nothing on these days">Choose other days above.</x-empty>
            @else
                <div class="max-h-[32rem] overflow-auto"><table class="w-full">
                    <thead class="sticky top-0 bg-card"><tr><th class="th">Day</th><th class="th text-right">Spend</th><th class="th text-right"><span class="sm:hidden">Impr.</span><span class="hidden sm:inline">Impressions</span></th><th class="th text-right">Clicks</th></tr></thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($perDay as $d)
                            <tr class="tnum"><td class="px-3 py-2 whitespace-nowrap">{{ Illuminate\Support\Carbon::parse($d->date)->format('j M Y') }}</td><td class="px-3 py-2 text-right">{{ Format::rupees($d->spend, 2) }}</td>
                                <td class="px-3 py-2 text-right">{{ Format::number($d->impressions) }}</td><td class="px-3 py-2 text-right">{{ Format::number($d->clicks) }}</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>
</div>
