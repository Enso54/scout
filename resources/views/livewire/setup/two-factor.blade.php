<x-setup-step :progress="$progress" heading="Set up the authenticator app">
    <p class="text-sm text-muted-foreground">Each login will also ask for a code from an authenticator app on your phone, such as Google Authenticator or Microsoft Authenticator. In the app, add an account and scan this code.</p>
    <div class="flex justify-center"><div class="rounded-md bg-white p-3">{!! $user->twoFactorQrCodeSvg() !!}</div></div>
    <div x-data="{ copied: false }">
        <p class="text-xs text-muted-foreground">Can't scan? In the app choose "Enter a setup key" and type or paste this key (time-based):</p>
        <div class="mt-1 flex flex-wrap items-center gap-2">
            <code class="tnum min-w-0 break-all rounded-md bg-background px-3 py-2 font-mono text-sm tracking-wider">{{ trim(chunk_split($setupKey, 4, ' ')) }}</code>
            <button type="button" class="btn-outline px-3" x-on:click="navigator.clipboard.writeText(@js($setupKey)); copied = true; setTimeout(() => copied = false, 2000)">
                <span x-show="!copied">Copy key</span><span x-show="copied" x-cloak>Copied</span></button>
        </div>
    </div>
    <form wire:submit="confirm" class="space-y-2 border-t border-border pt-4">
        <label class="label" for="code">The 6-digit code the app shows</label>
        <div class="flex gap-2">
            <input id="code" wire:model="code" inputmode="numeric" autocomplete="one-time-code" placeholder="123456" class="field tnum">
            <button class="btn-primary shrink-0">Confirm</button>
        </div>
        @error('code')<p class="text-xs text-destructive">{{ $message }}</p>@enderror
    </form>
</x-setup-step>
