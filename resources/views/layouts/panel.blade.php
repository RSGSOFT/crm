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

    <div class="flex min-h-full">
        <aside class="hidden w-64 shrink-0 flex-col bg-navy text-slate-300 md:flex">
            <a href="{{ route('panel.dashboard') }}" class="flex h-16 items-center px-6 text-lg font-semibold text-white">
                {{ config('app.name') }}
            </a>

            <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-4">
                <a href="{{ route('panel.dashboard') }}"
                   @class(['flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium', 'bg-white/10 text-white' => request()->routeIs('panel.dashboard'), 'hover:bg-white/5 hover:text-white' => ! request()->routeIs('panel.dashboard')])>
                    <x-heroicon-o-squares-2x2 class="size-5" />
                    {{ __('Overview') }}
                </a>

                @foreach (\App\Panel\Menu::for($user) as $group)
                    <div>
                        <div class="px-3 pb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $group['label'] }}</div>
                        <div class="space-y-1">
                            @foreach ($group['items'] as $item)
                                <a href="{{ $item['url'] }}"
                                   @class(['flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium', 'bg-white/10 text-white' => $item['active'], 'hover:bg-white/5 hover:text-white' => ! $item['active']])>
                                    <x-dynamic-component :component="'heroicon-o-'.$item['icon']" class="size-5" />
                                    <span class="flex-1">{{ $item['label'] }}</span>
                                    @if ($item['badge'])
                                        <span class="rounded-full bg-accent px-2 py-0.5 text-xs font-semibold text-white">{{ $item['badge'] }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex h-16 items-center justify-between gap-4 border-b border-line bg-white px-6">
                <h1 class="truncate text-lg font-semibold">{{ $title ?? '' }}</h1>

                <div class="flex items-center gap-4 text-sm">
                    <div class="flex items-center gap-1">
                        @foreach ((array) config('bots.admin.locales') as $locale => $name)
                            <form method="POST" action="{{ route('admin.locale', ['locale' => $locale]) }}">
                                @csrf
                                <button type="submit"
                                        @class(['rounded-md px-2 py-1 font-medium uppercase', 'bg-navy text-white' => app()->getLocale() === $locale, 'text-muted hover:bg-ground' => app()->getLocale() !== $locale])
                                        title="{{ $name }}">{{ $locale }}</button>
                            </form>
                        @endforeach
                    </div>

                    <span class="hidden text-muted sm:inline">{{ $user->name }}</span>

                    <form method="POST" action="{{ route('panel.logout') }}">
                        @csrf
                        <button type="submit" class="rounded-md px-2 py-1 font-medium text-muted hover:bg-ground hover:text-ink">{{ __('Log out') }}</button>
                    </form>
                </div>
            </header>

            <main class="flex-1 p-6">
                {{ $slot }}
            </main>
        </div>
    </div>
</body>
</html>
