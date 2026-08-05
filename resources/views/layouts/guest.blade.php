<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark:bg-zinc-900">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ config('app.name') }}</title>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @fluxAppearance
    </head>
    <body class="min-h-screen bg-zinc-50 dark:bg-zinc-900 antialiased">
        <div class="flex min-h-screen flex-col items-center justify-center gap-6 p-6">
            <div class="flex items-center gap-3">
                <flux:icon name="building-storefront" class="size-8 text-zinc-800 dark:text-white" />
                <span class="text-lg font-semibold text-zinc-800 dark:text-white">{{ config('app.name') }}</span>
            </div>

            <flux:card class="w-full max-w-sm">
                {{ $slot }}
            </flux:card>
        </div>

        @livewireScripts
        @fluxScripts
    </body>
</html>
