{{-- Pages before login: the login form, the two-step code screen, error pages. A centred card, as in Suvadi. --}}
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0a0a0a">
    <title>{{ $title ?? 'Log in' }} · Scout</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full items-center justify-center px-4 py-10">
    <main class="w-full max-w-sm">
        <div class="mb-6 text-center">
            {{-- No hospital name on pages anyone can open without logging in. --}}
            <div class="text-xl font-semibold tracking-tight">Scout</div>
        </div>
        <div class="card p-6">
            <x-flash />
            {{ $slot }}
        </div>
    </main>
</body>
</html>
