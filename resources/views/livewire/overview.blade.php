@php use App\Support\Format; use App\Support\Platform; @endphp
<div class="space-y-6 transition-opacity" wire:loading.class="opacity-60">
    <x-freshness />

    @foreach ($accounts as ['account' => $a])
        @if ($a->account_status !== 1)
            <div role="alert" class="flex items-start gap-3 rounded-lg border border-warning/40 bg-warning/10 px-4 py-3 text-warning">
                <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
                <span>Meta says the ad account is: {{ $a->statusLabel() }}. Balance due {{ Format::paise($a->balance_paise, 2) }}.</span>
            </div>
        @endif
    @endforeach

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        @foreach ([
            ['Spend this month', Format::rupees($thisMonth->spend), $today->format('M Y')],
            ['Spend last month', Format::rupees($lastMonth->spend), $today->subMonthNoOverflow()->format('M Y')],
            ["Spend in {$today->year} so far", Format::rupees($year->spend), '1 Jan – '.$today->format('j M')],
            ['Impressions this month', Format::number($thisMonth->impressions), $today->format('M Y')],
            ['Clicks this month', Format::number($thisMonth->clicks), 'All clicks, '.$today->format('M Y')],
        ] as $i => [$label, $value, $note])
            <div @class(['card min-w-0 p-4', 'col-span-2 lg:col-span-1' => $i === 2])>
                <div class="text-xs text-muted-foreground">{{ $label }}</div>
                <div class="tnum mt-1 truncate text-2xl font-bold" title="{{ $value }}">{{ $value }}</div>
                <div class="mt-1 text-xs text-muted-foreground">{{ $note }}</div>
            </div>
        @endforeach
    </div>

    @foreach ($accounts as ['account' => $a, 'percent' => $percent, 'left' => $left, 'rate' => $rate, 'runs_out' => $runsOut])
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

    <section class="card p-4 lg:p-6">
        <h2 class="text-base font-semibold lg:text-lg">Spend by month, {{ $today->year }}</h2>
        @if (! $byMonth)
            <x-empty title="No figures yet">They appear after the collector and the history backfill have run.</x-empty>
        @else
            <div class="relative mt-4 h-64 lg:h-80" wire:key="chart-{{ md5(json_encode($chart)) }}">
                <canvas x-data x-init="window.scoutChart($el, {{ Js::from($chart) }})" role="img" aria-label="Spend by month in {{ $today->year }}. The table below has the same figures."></canvas>
            </div>
            <details class="mt-4">
                <summary class="flex min-h-11 cursor-pointer items-center text-muted-foreground hover:text-foreground md:min-h-9">Show as a table</summary>
                {{-- One column per platform: Google's appears when step 4 collects it. --}}
                <table class="mt-2 w-full max-w-md">
                    <thead class="border-b border-border"><tr><th class="th pl-0">Month</th>@foreach ($byMonth as $p => $_)<th class="th pr-0 text-right">{{ Platform::name($p) }}</th>@endforeach</tr></thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($months as $m)
                            <tr><td class="py-2">{{ $chart['labels'][$loop->index] }}</td>@foreach ($byMonth as $spend)<td class="tnum py-2 text-right">{{ Format::rupees($spend[$m] ?? 0, 2) }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            </details>
        @endif
    </section>
</div>
