@php use App\Support\Format; use App\Support\Platform; @endphp
<div class="space-y-6 transition-opacity" wire:loading.class="opacity-60">
    <x-freshness />

    @foreach ($accounts as $a)
        @if (! $a->isActive())
            <div role="alert" class="flex items-start gap-3 rounded-lg border border-warning/40 bg-warning/10 px-4 py-3 text-warning">
                <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
                <span>{{ Platform::name($a->platform) }} says the ad account is: {{ $a->statusLabel() }}.@if ($a->balance_paise !== null) Balance due {{ Format::paise($a->balance_paise, 2) }}.@endif</span>
            </div>
        @endif
    @endforeach

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        @foreach ([
            ['Spend this month', $thisMonth, 'spend', $today->format('M Y')],
            ['Spend last month', $lastMonth, 'spend', $today->subMonthNoOverflow()->format('M Y')],
            ["Spend in {$today->year} so far", $year, 'spend', '1 Jan – '.$today->format('j M')],
            ['Impressions this month', $thisMonth, 'impressions', $today->format('M Y')],
            ['Clicks this month', $thisMonth, 'clicks', 'All clicks, '.$today->format('M Y')],
        ] as $i => [$label, $sums, $key, $note])
            @php $show = fn ($row) => $key === 'spend' ? Format::rupees($row->$key ?? 0) : Format::number($row->$key ?? 0); @endphp
            <div @class(['card min-w-0 p-4', 'col-span-2 lg:col-span-1' => $i === 2])>
                <div class="text-xs text-muted-foreground">{{ $label }}</div>
                <div class="tnum mt-1 truncate text-2xl font-bold" title="{{ $show($sums['all']) }}">{{ $show($sums['all']) }}</div>
                <div class="mt-1 text-xs text-muted-foreground">{{ $note }}</div>
                <dl class="tnum mt-3 space-y-1 border-t border-border pt-2 text-xs">
                    @foreach (Platform::ALL as $p => [$name])
                        <div class="flex flex-wrap justify-between gap-x-2"><dt class="text-muted-foreground">{{ $name }}</dt><dd>{{ $show($sums['platforms'][$p] ?? null) }}</dd></div>
                    @endforeach
                </dl>
            </div>
        @endforeach
    </div>

    @foreach ($limits as ['account' => $a, 'percent' => $percent, 'left' => $left, 'rate' => $rate, 'runs_out' => $runsOut])
        <section class="card p-4 lg:p-6">
            <h2 class="text-base font-semibold lg:text-lg">Meta spending limit</h2>
            @if ($percent === null)
                <p class="mt-2 text-muted-foreground">No spending limit is set on this ad account.</p>
            @else
                <div class="mt-3 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <span class="tnum"><span class="text-2xl font-bold">{{ Format::percent($percent) }}</span> used</span>
                    <span class="tnum text-muted-foreground">{{ Format::paise($a->amount_spent_paise) }} of {{ Format::paise($a->spend_cap_paise) }}</span>
                </div>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-muted" role="progressbar" aria-label="Spending limit used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round(min(100, $percent)) }}">
                    <div @class(['h-2 rounded-full', 'bg-destructive' => $percent >= 95, 'bg-warning' => $percent >= 80 && $percent < 95, 'bg-primary' => $percent < 80]) style="width: {{ round(min(100, $percent), 1) }}%"></div>
                </div>
                <p class="tnum mt-3">
                    @if ($left <= 0)
                        The limit is used up: ads can't run until it is raised or reset.
                    @elseif ($runsOut)
                        Runs out around <strong>{{ $runsOut->format('j M Y') }}</strong> <span class="text-muted-foreground">({{ Format::rupees($left) }} left, at {{ Format::rupees($rate) }} a day, the average of the last 30 days)</span>
                    @else
                        <span class="text-muted-foreground">{{ Format::rupees($left) }} left. Hardly any spend in the last 30 days, so no run-out date.</span>
                    @endif
                </p>
                <p class="mt-1 text-xs text-muted-foreground">Counted by Meta since the limit was last set or reset, not since 1 January.</p>
            @endif
        </section>
    @endforeach

    @if ($conversions)
        <section class="card p-4 lg:p-6">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-base font-semibold lg:text-lg">Google conversions recorded?</h2>
                @if ($conversions['count'] > 0)<span class="badge border-success/60 bg-success/10 text-success">Yes</span>
                @else<span class="badge border-warning/60 bg-warning/10 text-warning">No</span>@endif
            </div>
            <p class="tnum mt-2">{{ $conversions['count'] > 0 ? Format::count($conversions['count']).' conversions in the last 30 days.' : 'Google counted none in the last 30 days. Check the conversion actions in Google Ads.' }}
                <span class="text-muted-foreground">Google counts whatever its conversion goals include, map directions too, so not every one is a lead.</span></p>
            <details class="mt-2">
                <summary class="flex min-h-11 cursor-pointer items-center text-muted-foreground hover:text-foreground md:min-h-9">Conversion actions switched on ({{ $conversions['actions']->count() }})</summary>
                <ul class="mt-2 divide-y divide-border">
                    @forelse ($conversions['actions'] as $action)
                        <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2">
                            <span class="min-w-0"><span class="[overflow-wrap:anywhere]">{{ $action->name }}</span>
                                <span class="block text-xs text-muted-foreground">{{ $action->primary_for_goal ? 'Primary' : 'Secondary' }} · {{ Format::words($action->category) }}</span></span>
                            <span @class(['tnum text-xs', 'text-success' => $action->isRecording(), 'text-muted-foreground' => ! $action->isRecording()])>{{ $action->last_conversion_date ? 'Last conversion '.$action->last_conversion_date->format('j M Y') : 'Never recorded one' }}</span>
                        </li>
                    @empty
                        <li class="py-2 text-muted-foreground">None.</li>
                    @endforelse
                </ul>
            </details>
        </section>
    @endif

    <section class="card p-4 lg:p-6">
        <h2 class="text-base font-semibold lg:text-lg">Spend by month, {{ $today->year }}</h2>
        @if (! $byMonth)
            <x-empty title="No figures yet">They appear after the collector and the history backfill have run.</x-empty>
        @else
            @if (count($byMonth) > 1)<p class="mt-1 text-xs text-muted-foreground">The whole column is the total of {{ collect($byMonth)->keys()->map(Platform::name(...))->join(' and ') }}.</p>@endif
            <div class="relative mt-4 h-64 lg:h-80" wire:key="chart-{{ md5(json_encode($chart)) }}">
                <canvas x-data x-init="window.scoutChart($el, {{ Js::from($chart) }})" role="img" aria-label="Spend by month in {{ $today->year }}. The table below has the same figures."></canvas>
            </div>
            <details class="mt-4">
                <summary class="flex min-h-11 cursor-pointer items-center text-muted-foreground hover:text-foreground md:min-h-9">Show as a table</summary>
                <table class="mt-2 w-full max-w-md">
                    <thead class="border-b border-border"><tr><th class="th pl-0">Month</th>@foreach ($byMonth as $p => $_)<th class="th pr-0 text-right">{{ Platform::name($p) }}</th>@endforeach @if (count($byMonth) > 1)<th class="th pr-0 text-right">Total</th>@endif</tr></thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($months as $m)
                            <tr><td class="py-2">{{ $chart['labels'][$loop->index] }}</td>@foreach ($byMonth as $spend)<td class="tnum py-2 text-right">{{ Format::rupees($spend[$m] ?? 0, 2) }}</td>@endforeach @if (count($byMonth) > 1)<td class="tnum py-2 text-right font-medium">{{ Format::rupees(array_sum(array_column($byMonth, $m)), 2) }}</td>@endif</tr>
                        @endforeach
                    </tbody>
                </table>
            </details>
        @endif
    </section>
</div>
