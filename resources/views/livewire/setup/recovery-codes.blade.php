<x-setup-step :progress="$progress" heading="Save your recovery codes">
    <p class="text-sm text-success">Two-step login is on.</p>
    <x-recovery-codes :codes="$codes" />
    <p class="text-xs text-muted-foreground">They are shown only here. Later you can see them again, or make new ones, under Account → Recovery codes, after typing your password.</p>
    <form wire:submit="finish" class="space-y-3">
        <label class="flex min-h-11 items-center gap-3"><input type="checkbox" wire:model="saved" class="size-4 shrink-0 accent-primary"> I've saved these codes somewhere safe</label>
        @error('saved')<p class="text-xs text-destructive">{{ $message }}</p>@enderror
        <button class="btn-primary w-full">Continue to Scout</button>
    </form>
</x-setup-step>
