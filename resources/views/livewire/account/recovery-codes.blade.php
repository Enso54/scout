<div class="max-w-xl space-y-4">
    <x-flash />
    <div class="card space-y-3 p-4 md:p-6">
        <p class="text-muted-foreground">Recovery codes let you log in if you lose your phone. Each one works once.</p>
        @if ($codes)
            <x-recovery-codes :codes="$codes" />
            <button type="button" wire:click="hide" class="btn-outline">Hide codes</button>
        @else
            <form wire:submit="show" class="space-y-3">
                <div>
                    <label class="label" for="confirm-pw">Your password</label>
                    <input id="confirm-pw" type="password" wire:model="confirmPassword" autocomplete="current-password" class="field">
                    @error('confirmPassword')<p class="mt-1 text-xs text-destructive">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-wrap gap-2">
                    <button class="btn-primary">Show my codes</button>
                    <button type="button" wire:click="regenerate" class="btn-outline">Make new codes</button>
                </div>
                <p class="text-xs text-muted-foreground">New codes replace the old ones, which stop working.</p>
            </form>
        @endif
    </div>
</div>
