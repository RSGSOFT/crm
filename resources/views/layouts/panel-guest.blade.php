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
<body class="flex min-h-full items-center justify-center bg-navy p-6 text-ink antialiased">
    <div class="w-full max-w-sm">
        <div class="mb-6 text-center text-xl font-semibold text-white">{{ config('app.name') }}</div>
        <div class="rounded-2xl bg-white p-8 shadow-xl">
            {{ $slot }}
        </div>
    </div>
</body>
</html>
