<x-setup-step :progress="$progress" heading="Choose your own password">
    <p class="text-sm text-muted-foreground">You logged in with a temporary password. Choose a new one that only you know. Other devices will be logged out.</p>
    <form wire:submit="save" class="space-y-3">
        <div><label class="label" for="cp">Temporary (current) password</label><input id="cp" type="password" wire:model="current_password" autocomplete="current-password" class="field">
            @error('current_password')<p class="mt-1 text-xs text-destructive">{{ $message }}</p>@enderror</div>
        <div><label class="label" for="np">New password (at least 12 characters)</label><input id="np" type="password" wire:model="password" autocomplete="new-password" class="field">
            @error('password')<p class="mt-1 text-xs text-destructive">{{ $message }}</p>@enderror</div>
        <div><label class="label" for="np2">New password again</label><input id="np2" type="password" wire:model="password_confirmation" autocomplete="new-password" class="field"></div>
        <button class="btn-primary w-full">Save and continue</button>
    </form>
</x-setup-step>
