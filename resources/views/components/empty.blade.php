@props(['title'])
<div class="flex flex-col items-center justify-center gap-2 px-6 py-12 text-center">
    <x-icon name="inbox-empty" class="size-8 text-muted-foreground" />
    <p class="text-base font-semibold">{{ $title }}</p>
    <div class="max-w-sm text-muted-foreground">{{ $slot }}</div>
</div>
