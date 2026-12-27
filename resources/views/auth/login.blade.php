<x-layouts.guest title="Log in">
    <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="label">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="field"
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email')<p id="email-error" class="mt-1 text-xs text-destructive">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password" class="label">Password</label>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="field">
        </div>
        <button class="btn-primary w-full">Log in</button>
        <p class="text-center text-xs text-muted-foreground">Forgot your password or lost your phone? It is reset on the server.</p>
    </form>
</x-layouts.guest>
