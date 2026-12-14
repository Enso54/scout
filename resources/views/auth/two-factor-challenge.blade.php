<x-layouts.guest title="Two-step login">
    {{-- One box, no script: App\Http\Middleware\TwoFactorChallenge sends 6 digits as an app code, anything else as a recovery code. --}}
    <form method="POST" action="{{ route('two-factor.login.store') }}" class="space-y-4">
        @csrf
        @php $failed = $errors->has('code') || $errors->has('recovery_code'); @endphp
        <div>
            <label for="code" class="label">Authenticator code or recovery code</label>
            <input id="code" name="code" type="text" required autofocus autocomplete="one-time-code" autocapitalize="off" spellcheck="false"
                   maxlength="64" class="field font-mono tracking-wide" aria-describedby="code-help{{ $failed ? ' code-error' : '' }}" @if ($failed) aria-invalid="true" @endif>
            <p id="code-help" class="mt-1 text-xs text-muted-foreground">The 6-digit code from your authenticator app, or one of your recovery codes if you don't have your phone.</p>
            @if ($failed)<p id="code-error" class="mt-1 text-xs text-destructive">That code didn't work. Check it and try again.</p>@endif
        </div>
        <button class="btn-primary w-full">Continue</button>
        <a href="{{ route('login') }}" class="block text-center text-xs text-muted-foreground underline-offset-4 hover:text-foreground hover:underline">Back to the login page</a>
    </form>
</x-layouts.guest>
