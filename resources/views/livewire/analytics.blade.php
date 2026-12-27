@php use App\Support\Format; use App\Support\Objective; @endphp
<div class="space-y-6">
    <x-freshness />
    <div class="space-y-3">
        <h2 class="text-base font-semibold lg:text-lg">Best and worst ads</h2>
        <div class="flex flex-wrap items-end gap-3">
            <div><label class="label" for="period">Period</label>
                <select id="period" wire:model.live="period" class="field w-auto">
                    @foreach (App\Livewire\Analytics::PERIODS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select></div>
            <p class="tnum pb-2 text-xs text-muted-foreground">{{ $from->format('j M Y') }} – {{ $to->format('j M Y') }} · ads that spent {{ Format::rupees($minimum) }} or more</p>
        </div>
    </div>

    <div class="space-y-6 transition-opacity" wire:loading.class="opacity-60">
        @forelse ($groups as ['objective' => $o, 'count' => $count, 'best' => $best, 'worst' => $worst])
            <section class="space-y-3" wire:key="group-{{ $o->value }}">
                <div><h3 class="text-base font-semibold">{{ $o->label() }} <span class="tnum text-xs font-normal text-muted-foreground">{{ $count }} {{ Str::plural('ad', $count) }}</span></h3>
                    <p class="text-xs text-muted-foreground">Ranked by {{ Str::lcfirst($o->costLabel()) }}, cheapest first.
                        @if ($o === Objective::Awareness) Reach is each day's added up, so someone reached on two days counts twice.
                        @elseif ($o === Objective::Leads) A lead is a form or website lead, a phone call, or a chat started.
                        @endif</p></div>
                <div class="grid items-start gap-3 xl:grid-cols-2">
                    @foreach (['Best' => $best, 'Worst' => $worst] as $title => $ads)
                        @continue($ads->isEmpty())
                        <div class="card">
                            <h4 @class(['border-b border-border px-4 py-3 font-medium', 'text-success' => $title === 'Best', 'text-destructive' => $title === 'Worst'])>{{ $title }} {{ $ads->count() }}</h4>
                            <ol class="divide-y divide-border">
                                @foreach ($ads as $ad)
                                    <li class="space-y-2 p-4">
                                        <div class="flex items-start justify-between gap-4">
                                            <div class="min-w-0"><div class="font-medium [overflow-wrap:anywhere]">{{ $ad['name'] }}</div>
                                                <a href="{{ route('campaigns.show', $ad['campaign_id']) }}" wire:navigate class="text-xs text-muted-foreground [overflow-wrap:anywhere] hover:underline">{{ $ad['campaign'] }}</a></div>
                                            <div class="tnum shrink-0 text-right"><div class="font-semibold">{{ $ad['cost'] === null ? 'None' : Format::rupees($ad['cost'], $ad['cost'] < 1 ? 3 : 2) }}</div>
                                                <div class="max-w-28 text-xs text-muted-foreground">{{ $ad['cost'] === null ? 'no '.Str::lower($o->resultLabel()) : Str::lcfirst($o->costLabel()) }}</div></div>
                                        </div>
                                        <div class="tnum flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                            <span>Spend <span class="text-foreground">{{ Format::rupees($ad['spend']) }}</span></span>
                                            <span>{{ $o->resultLabel() }} <span class="text-foreground">{{ Format::number($ad['results']) }}</span></span>
                                            @if ($o === Objective::Traffic)<span>Link CTR <span class="text-foreground">{{ Format::percent($ad['ctr'], 2) }}</span></span>@endif
                                        </div>
                                        <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                            @if ($ad['rankings'])
                                                @foreach (['Quality' => 'quality_ranking', 'Engagement' => 'engagement_rate_ranking', 'Conversion' => 'conversion_rate_ranking'] as $label => $key)
                                                    <span>{{ $label }}: <span class="text-foreground">{{ Format::ranking($ad['rankings']->$key) }}</span></span>
                                                @endforeach
                                            @else
                                                <span>Meta gave no quality rankings</span>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="card"><x-empty title="No ads to rank">No ad spent {{ Format::rupees($minimum) }} or more in this period.
                @if ($period !== '3months')<div><button type="button" wire:click="$set('period', '3months')" class="btn-outline mt-3">Show the last 3 months</button></div>@endif</x-empty></div>
        @endforelse
    </div>
</div>
