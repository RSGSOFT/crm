<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full flex-col bg-navy text-white antialiased">
    <header class="flex items-center justify-between px-6 py-5 sm:px-10">
        <div class="text-lg font-semibold">{{ config('app.name') }}</div>

        <div class="flex items-center gap-1 text-sm">
            @foreach ((array) config('bots.admin.locales') as $locale => $name)
                <form method="POST" action="{{ route('admin.locale', ['locale' => $locale]) }}">
                    @csrf
                    <button type="submit"
                            @class(['rounded-md px-2 py-1 font-medium uppercase', 'bg-white text-navy' => app()->getLocale() === $locale, 'text-slate-300 hover:bg-white/10' => app()->getLocale() !== $locale])
                            title="{{ $name }}">{{ $locale }}</button>
                </form>
            @endforeach
        </div>
    </header>

    <main class="flex flex-1 items-center px-6 py-16 sm:px-10">
        <div class="mx-auto w-full max-w-3xl">
            <h1 class="text-4xl font-semibold leading-tight sm:text-5xl">{{ __('Service and support for RSG clients') }}</h1>
            <p class="mt-6 max-w-2xl text-lg text-slate-300">
                {{ __('RSG supplies retail solutions and POS equipment. This is the service desk where our team looks after the equipment and questions of our clients.') }}
            </p>

            <div class="mt-10">
                <a href="{{ route('panel.login') }}"
                   class="inline-block rounded-lg bg-accent px-6 py-3 text-base font-semibold text-white hover:bg-accent/90">
                    {{ __('Log in for staff') }}
                </a>
            </div>
        </div>
    </main>

    <footer class="px-6 py-5 text-sm text-slate-400 sm:px-10">© {{ date('Y') }} RSG</footer>
</body>
</html>
