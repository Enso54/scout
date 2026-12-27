@php use App\Support\Format; use App\Support\Platform; @endphp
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

    <div class="space-y-8 transition-opacity" wire:loading.class="opacity-60">
        @forelse ($platforms as $platform => $groups)
            <section class="space-y-6" wire:key="platform-{{ $platform }}">
                <h2 class="border-b border-border pb-2 text-base font-semibold lg:text-lg">{{ Platform::name($platform) }}</h2>
                @foreach ($groups as $group)
                    <section class="space-y-3" wire:key="group-{{ $group['key'] }}">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1"><h3 class="text-base font-semibold">{{ $group['title'] }} <span class="tnum text-xs font-normal text-muted-foreground">{{ $group['count'] }} {{ Str::plural($group['noun'], $group['count']) }}</span></h3>
                                <span class="badge border-border bg-muted text-foreground">Ranked by: {{ Str::lcfirst($group['ranked_by']) }}</span></div>
                            <p class="text-xs text-muted-foreground">Cheapest first{{ $group['then'] ? ', '.$group['then'] : '' }}. {{ $group['note'] }}</p>
                        </div>
                        <div class="grid items-start gap-3 xl:grid-cols-2">
                            @foreach (['Best' => $group['best'], 'Worst' => $group['worst']] as $title => $ads)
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
                                                        <div class="max-w-28 text-xs text-muted-foreground">{{ $ad['cost'] === null ? $group['none'] : Str::lcfirst($group['ranked_by']) }}</div></div>
                                                </div>
                                                <div class="tnum flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                                    @foreach ($ad['facts'] as $label => $value)<span>{{ $label }} <span class="text-foreground">{{ $value }}</span></span>@endforeach
                                                </div>
                                                @if ($ad['rankings'] !== null)
                                                    <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                                        @forelse ($ad['rankings'] as $label => $value)<span>{{ $label }}: <span class="text-foreground">{{ $value }}</span></span>
                                                        @empty<span>Meta gave no quality rankings</span>
                                                        @endforelse
                                                    </div>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ol>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </section>
        @empty
            <div class="card"><x-empty title="No ads to rank">No ad spent {{ Format::rupees($minimum) }} or more in this period.
                @if ($period !== '3months')<div><button type="button" wire:click="$set('period', '3months')" class="btn-outline mt-3">Show the last 3 months</button></div>@endif</x-empty></div>
        @endforelse
    </div>
</div>
