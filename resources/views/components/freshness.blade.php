{{-- How old each platform's figures are, from collector_runs. Collected every 15 minutes, so 45 minutes means missed runs. --}}
@props(['platform' => null])
<div {{ $attributes->class(['space-y-1 text-xs text-muted-foreground']) }}>
    @foreach ($platform ? [$platform] : array_keys(App\Support\Platform::ALL) as $p)
        @php
            $name = App\Support\Platform::name($p);
            $runs = App\Models\CollectorRun::where(['platform' => $p, 'kind' => 'collect']);
            $last = (clone $runs)->where('status', 'success')->latest('finished_at')->first();
            $problem = (clone $runs)->whereIn('status', ['failed', 'stopped'])->when($last, fn ($q) => $q->where('id', '>', $last->id))->latest('id')->first();
            $old = $last && $last->finished_at->lt(now()->subMinutes(45));
        @endphp
        <div>
            @if ($last)
                <span @class(['text-warning' => $old]) title="{{ $last->finished_at->format('j M Y, g:i a') }}">{{ $name }}: updated {{ (int) $last->finished_at->diffInMinutes(now()) < 1 ? 'just now' : $last->finished_at->diffForHumans(short: true) }}{{ $old ? ' (out of date)' : '' }}</span>
            @else
                <span>{{ $name }}: nothing collected yet</span>
            @endif
            @if ($problem)
                <span class="mt-1 block text-destructive [overflow-wrap:anywhere]">{{ $name }}'s last run {{ $problem->status === 'stopped' ? 'stopped' : 'failed' }} {{ $problem->finished_at?->diffForHumans(short: true) }}: {{ $problem->error }}</span>
            @endif
        </div>
    @endforeach
</div>
