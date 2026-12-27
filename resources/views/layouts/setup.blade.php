{{-- First-login steps (App\Livewire\Setup): one card, no sidebar or navigation; logging out always works. --}}
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0a0a0a">
    <title>{{ $title ?? 'Set up your login' }} · Scout</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full items-start justify-center px-4 py-8 sm:items-center">
    <main class="w-full max-w-md">
        <div class="mb-4 flex items-center justify-between gap-3">
            <span class="text-xl font-semibold tracking-tight">Scout</span>
            <form method="POST" action="{{ route('logout') }}">@csrf
                <button class="btn-ghost px-3 text-sm">Log out</button>
            </form>
        </div>
        {{ $slot }}
        <p class="mt-4 text-center text-xs text-muted-foreground">Logged in as {{ auth()->user()?->email }}</p>
    </main>
<style nonce="{{ Vite::cspNonce() }}">[x-cloak]{display:none!important}</style>
</body>
</html>
