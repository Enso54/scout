{{-- Card for one first-login step: "Step 1 of 3", the heading, then the step's content. --}}
@props(['progress', 'heading'])
<div class="card space-y-4 p-5 sm:p-6">
    <div>
        <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Step {{ $progress[0] }} of {{ $progress[1] }}</p>
        <h1 class="mt-1 text-lg font-semibold">{{ $heading }}</h1>
    </div>
    {{ $slot }}
</div>
