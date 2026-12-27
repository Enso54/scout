{{-- The app shell (docs/design.md, "Scout differences"). Desktop (1024 px and up): the sidebar, 260 px, collapsible to
     64 px, the choice remembered (App\Support\Sidebar). Below that: a bottom tab bar with More. The top bar holds the
     page title and the account menu on every size. --}}
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0a0a0a">
    <title>{{ $title ?? 'Scout' }} · Scout</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $user = auth()->user();
    $collapsed = App\Support\Sidebar::collapsed(request());
    // [route, label, icon]
    $menu = [
        ['home', 'Overview', 'dashboard'],
        ['campaigns', 'Campaigns', 'megaphone'],
        ['analytics', 'Analytics', 'chart'],
        ['alerts', 'Alerts', 'bell'],
        ['settings', 'Settings', 'settings'],
        ['audit-log', 'Audit log', 'scroll'],
    ];
    $tabs = array_slice($menu, 0, 3);
    $more = array_slice($menu, 3);
    // A campaign's own page keeps Campaigns marked.
    $here = fn (string $route) => request()->routeIs($route, $route.'.*');
    $moreActive = collect($more)->contains(fn ($m) => $here($m[0]));
@endphp
<body class="h-full">
<div class="min-h-full lg:flex">
    {{-- Desktop sidebar --}}
    <aside id="sidebar" @if ($collapsed) data-collapsed @endif
           class="group/side sticky top-0 hidden h-screen shrink-0 flex-col border-r border-border bg-background transition-[width] duration-200 lg:flex lg:w-[260px] lg:data-collapsed:w-16">
        <div class="flex h-14 items-center gap-2 border-b border-border px-3">
            <span class="px-2 text-base font-semibold tracking-tight group-data-collapsed/side:sr-only">Scout</span>
            <button type="button" data-sidebar-toggle aria-controls="sidebar" aria-expanded="{{ $collapsed ? 'false' : 'true' }}"
                    title="Collapse or expand the menu" class="btn-ghost ml-auto px-2 group-data-collapsed/side:mx-auto">
                <x-icon name="panel-left" /><span class="sr-only">Collapse or expand the menu</span></button>
        </div>
        <nav class="flex-1 space-y-1 p-3" aria-label="Main">
            @foreach ($menu as [$route, $label, $icon])
                <a href="{{ route($route) }}" wire:navigate title="{{ $label }}" @if ($here($route)) aria-current="page" @endif
                   @class(['flex h-9 items-center gap-3 rounded-md px-3 font-medium transition-colors duration-150 group-data-collapsed/side:justify-center group-data-collapsed/side:px-0',
                    'bg-primary/10 text-foreground' => $here($route), 'text-muted-foreground hover:bg-muted hover:text-foreground' => ! $here($route)])>
                    <x-icon :name="$icon" class="size-4 shrink-0" /><span class="truncate group-data-collapsed/side:sr-only">{{ $label }}</span>
                </a>
            @endforeach
        </nav>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        {{-- Top bar --}}
        <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-border bg-background/80 px-4 backdrop-blur lg:px-8">
            <h1 class="min-w-0 flex-1 truncate text-xl font-semibold lg:text-2xl">{{ $title ?? 'Scout' }}</h1>
            <div class="relative" x-data="{ open: false }" x-on:keydown.escape.window="if (open) { open = false; $refs.button.focus() }" x-on:click.outside="open = false">
                <button type="button" x-ref="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="menu" aria-controls="account-menu"
                        class="btn-ghost gap-2 px-2 sm:px-3">
                    <x-icon name="user" class="size-4 shrink-0" /><span class="hidden max-w-48 truncate sm:inline">{{ $user?->name }}</span>
                    <x-icon name="chevron-down" class="size-4 shrink-0" /><span class="sr-only">Account menu</span>
                </button>
                <div id="account-menu" role="menu" x-show="open" x-cloak x-transition.opacity.duration.150ms
                     class="absolute right-0 top-full z-40 mt-2 w-64 rounded-lg border border-border bg-card p-1 shadow-xl shadow-black/50">
                    <div class="border-b border-border px-3 py-2">
                        <div class="truncate font-medium">{{ $user?->name }}</div>
                        <div class="truncate text-xs text-muted-foreground">{{ $user?->email }}</div>
                    </div>
                    <a role="menuitem" href="{{ route('account.password') }}" wire:navigate class="mt-1 flex min-h-11 items-center gap-3 rounded-md px-3 hover:bg-muted md:min-h-9"><x-icon name="key" />Change password</a>
                    <a role="menuitem" href="{{ route('account.recovery-codes') }}" wire:navigate class="flex min-h-11 items-center gap-3 rounded-md px-3 hover:bg-muted md:min-h-9"><x-icon name="shield" />Recovery codes</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf
                        <button role="menuitem" class="flex min-h-11 w-full items-center gap-3 rounded-md px-3 text-muted-foreground hover:bg-muted hover:text-foreground md:min-h-9"><x-icon name="logout" />Log out</button>
                    </form>
                </div>
            </div>
        </header>

        <main class="flex-1 px-4 pb-28 pt-4 lg:px-8 lg:pb-10 lg:pt-6">
            {{ $slot }}
        </main>
    </div>
</div>

{{-- Phone and tablet bottom tab bar --}}
<nav x-data="{ more: false }" x-on:keydown.escape.window="more = false" class="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden" aria-label="Main">
    <div class="grid grid-cols-4">
        @foreach ($tabs as [$route, $label, $icon])
            <a href="{{ route($route) }}" wire:navigate @if ($here($route)) aria-current="page" @endif
               @class(['flex h-14 flex-col items-center justify-center gap-1 text-xs', 'text-foreground' => $here($route), 'text-muted-foreground' => ! $here($route)])>
                <x-icon :name="$icon" class="size-5" />{{ $label }}</a>
        @endforeach
        <button type="button" x-on:click="more = true" x-bind:aria-expanded="more" aria-controls="more-sheet"
                @class(['flex h-14 flex-col items-center justify-center gap-1 text-xs', 'text-foreground' => $moreActive, 'text-muted-foreground' => ! $moreActive])>
            <x-icon name="more" class="size-5" />More</button>
    </div>
    <div x-show="more" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-black/60" x-on:click="more = false"></div>
    <div id="more-sheet" x-show="more" x-cloak x-transition class="fixed inset-x-0 bottom-0 z-50 rounded-t-xl border-t border-border bg-card p-4 pb-[calc(1rem+env(safe-area-inset-bottom))]" role="dialog" aria-label="More">
        <div class="mb-3 flex items-center justify-between">
            <div class="font-medium">More</div>
            <button type="button" class="btn-ghost px-3" x-on:click="more = false"><x-icon name="x" /><span class="sr-only">Close</span></button>
        </div>
        @foreach ($more as [$route, $label, $icon])
            <a href="{{ route($route) }}" wire:navigate @if ($here($route)) aria-current="page" @endif class="flex h-12 items-center gap-3 rounded-md px-3 hover:bg-muted"><x-icon :name="$icon" />{{ $label }}</a>
        @endforeach
    </div>
</nav>
<style nonce="{{ Vite::cspNonce() }}">[x-cloak]{display:none!important}</style>
</body>
</html>
