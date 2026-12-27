<div class="max-w-xl">
    <x-flash />
    <form wire:submit="changePassword" class="card space-y-3 p-4 md:p-6">
        <p class="text-muted-foreground">Other devices are logged out when you change it.</p>
        <div><label class="label" for="cp">Current password</label><input id="cp" type="password" wire:model="current_password" autocomplete="current-password" class="field">
            @error('current_password')<p class="mt-1 text-xs text-destructive">{{ $message }}</p>@enderror</div>
        <div><label class="label" for="np">New password (at least 12 characters)</label><input id="np" type="password" wire:model="password" autocomplete="new-password" class="field">
            @error('password')<p class="mt-1 text-xs text-destructive">{{ $message }}</p>@enderror</div>
        <div><label class="label" for="np2">New password again</label><input id="np2" type="password" wire:model="password_confirmation" autocomplete="new-password" class="field"></div>
        <button class="btn-primary">Change password</button>
    </form>
</div>
