{{-- How old the figures are, from collector_runs. Collected every 15 minutes, so 45 minutes means missed runs. --}}
@php
    $runs = App\Models\CollectorRun::where(['platform' => 'meta', 'kind' => 'collect']);
    $last = (clone $runs)->where('status', 'success')->latest('finished_at')->first();
    $problem = (clone $runs)->whereIn('status', ['failed', 'stopped'])->when($last, fn ($q) => $q->where('id', '>', $last->id))->latest('id')->first();
    $old = $last && $last->finished_at->lt(now()->subMinutes(45));
@endphp
<div {{ $attributes->class(['text-xs text-muted-foreground']) }}>
    @if ($last)
        <span @class(['text-warning' => $old]) title="{{ $last->finished_at->format('j M Y, g:i a') }}">Meta: updated {{ (int) $last->finished_at->diffInMinutes(now()) < 1 ? 'just now' : $last->finished_at->diffForHumans(short: true) }}{{ $old ? ' (out of date)' : '' }}</span>
    @else
        <span>Meta: nothing collected yet</span>
    @endif
    @if ($problem)
        <span class="mt-1 block text-destructive">Last run {{ $problem->status === 'stopped' ? 'stopped' : 'failed' }} {{ $problem->finished_at?->diffForHumans(short: true) }}: {{ $problem->error }}</span>
    @endif
</div>
