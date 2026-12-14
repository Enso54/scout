{{-- Recovery codes with a copy button: first-login step 3 and Account → Recovery codes. --}}
@props(['codes'])
<div class="rounded-md border border-warning/40 bg-warning/10 p-3" x-data="{ copied: false }">
    <p class="text-sm text-warning">Each code works once, to log in if you lose your phone. Keep them somewhere safe, such as a password manager.</p>
    <ul class="tnum mt-3 grid gap-x-3 gap-y-1 font-mono text-sm sm:grid-cols-2">@foreach ($codes as $c)<li>{{ $c }}</li>@endforeach</ul>
    <button type="button" class="btn-outline mt-3 px-3" x-on:click="navigator.clipboard.writeText(@js(implode("\n", $codes))); copied = true; setTimeout(() => copied = false, 2000)">
        <span x-show="!copied">Copy codes</span><span x-show="copied" x-cloak>Copied</span></button>
</div>
