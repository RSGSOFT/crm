<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ ($title ?? null) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full bg-ground text-ink antialiased">
    @php($user = auth()->user())

    <a href="#content"
       class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:rounded-control focus:bg-surface focus:px-4 focus:py-2 focus:text-sm focus:font-semibold">
        {{ __('Skip to content') }}
    </a>

    {{-- On a narrow screen the menu is hidden; the button in the header opens it over the page. --}}
    <div class="flex min-h-full" x-data="{ menu: false }" x-on:keydown.escape.window="menu = false">
        <div x-show="menu" x-cloak x-on:click="menu = false" class="fixed inset-0 z-30 bg-navy/60 md:hidden" aria-hidden="true"></div>

        <aside id="panel-menu"
               class="on-dark hidden w-64 shrink-0 flex-col bg-navy text-slate-300 md:flex"
               x-bind:class="menu && 'max-md:fixed max-md:inset-y-0 max-md:left-0 max-md:z-40 max-md:flex'">
            <a href="{{ route('panel.dashboard') }}" class="flex h-16 shrink-0 items-center px-6 text-lg font-semibold text-white">
                {{ config('app.name') }}
            </a>

            <nav aria-label="{{ __('Menu') }}" class="flex-1 space-y-6 overflow-y-auto px-3 py-4">
                <x-ui.nav-item :href="route('panel.dashboard')" icon="squares-2x2" :active="request()->routeIs('panel.dashboard')">
                    {{ __('Overview') }}
                </x-ui.nav-item>

                @foreach (\App\Panel\Menu::for($user) as $group)
                    <div>
                        <div class="px-3 pb-2 text-xs font-semibold tracking-wider text-slate-400 uppercase">{{ $group['label'] }}</div>
                        <div class="space-y-1">
                            @foreach ($group['items'] as $item)
                                <x-ui.nav-item :href="$item['url']" :icon="$item['icon']" :active="$item['active']" :badge="$item['badge']">
                                    {{ $item['label'] }}
                                </x-ui.nav-item>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex h-16 shrink-0 items-center gap-3 border-b border-line bg-surface px-4 sm:px-6">
                <button type="button" class="rounded-control p-2 text-muted hover:bg-ground hover:text-ink md:hidden"
                        x-on:click="menu = ! menu" x-bind:aria-expanded="menu.toString()" aria-controls="panel-menu" aria-label="{{ __('Menu') }}">
                    <x-heroicon-o-bars-3 class="size-6" aria-hidden="true" />
                </button>

                <h1 class="min-w-0 flex-1 truncate text-lg font-semibold">{{ $title ?? '' }}</h1>

                <div class="flex items-center gap-2 text-sm sm:gap-4">
                    <x-ui.locale-switch />

                    <span class="hidden max-w-48 truncate text-muted sm:inline">{{ $user->name }}</span>

                    <form method="POST" action="{{ route('panel.logout') }}">
                        @csrf
                        <x-ui.button type="submit" variant="ghost" size="sm">{{ __('Log out') }}</x-ui.button>
                    </form>
                </div>
            </header>

            <main id="content" class="flex-1 p-4 sm:p-6">
                {{ $slot }}
            </main>
        </div>
    </div>
</body>
</html>
