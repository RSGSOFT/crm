<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="on-dark flex min-h-full flex-col bg-navy text-white antialiased">
    <header class="flex items-center justify-between gap-4 px-6 py-5 sm:px-10">
        <div class="text-lg font-semibold">{{ config('app.name') }}</div>

        <x-ui.locale-switch tone="dark" />
    </header>

    <main class="flex flex-1 items-center px-6 py-16 sm:px-10">
        <div class="mx-auto w-full max-w-3xl">
            <h1 class="text-4xl leading-tight font-semibold sm:text-5xl">{{ __('Service and support for RSG clients') }}</h1>
            <p class="mt-6 max-w-2xl text-lg text-slate-300">
                {{ __('RSG supplies retail solutions and POS equipment. This is the service desk where our team looks after the equipment and questions of our clients.') }}
            </p>

            <div class="mt-10">
                <x-ui.button :href="route('panel.login')" variant="primary" size="lg">{{ __('Log in for staff') }}</x-ui.button>
            </div>
        </div>
    </main>

    <footer class="px-6 py-5 text-sm text-slate-400 sm:px-10">© {{ date('Y') }} RSG</footer>
</body>
</html>
