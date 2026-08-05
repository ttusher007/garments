<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ?? config('app.name') }}</title>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @fluxAppearance
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-900">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <flux:sidebar.brand href="{{ route('dashboard') }}" name="{{ config('app.name') }}" wire:navigate>
                    <x-slot name="logo" class="rounded-lg bg-accent text-accent-foreground">
                        <flux:icon.building-storefront variant="micro" class="size-4" />
                    </x-slot>
                </flux:sidebar.brand>
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:navlist>
                    <flux:navlist.item icon="home" href="{{ route('dashboard') }}" :current="request()->routeIs('dashboard')" wire:navigate>
                        Dashboard
                    </flux:navlist.item>

                    @can('accounts.reports')
                        <flux:navlist.group heading="Reports" expandable :expanded="request()->routeIs('reports.*')">
                            <flux:navlist.item href="{{ route('reports.pl') }}" :current="request()->routeIs('reports.pl')" wire:navigate>Profit &amp; Loss</flux:navlist.item>
                            <flux:navlist.item href="{{ route('reports.balance-sheet') }}" :current="request()->routeIs('reports.balance-sheet')" wire:navigate>Balance Sheet</flux:navlist.item>
                            <flux:navlist.item href="{{ route('reports.ledger') }}" :current="request()->routeIs('reports.ledger')" wire:navigate>Ledger Report</flux:navlist.item>
                            <flux:navlist.item href="{{ route('reports.day-book') }}" :current="request()->routeIs('reports.day-book')" wire:navigate>Day Book</flux:navlist.item>
                            <flux:navlist.item href="{{ route('reports.trial-balance') }}" :current="request()->routeIs('reports.trial-balance')" wire:navigate>Trial Balance</flux:navlist.item>
                        </flux:navlist.group>
                    @endcan

                    @canany(['journals.manage'])
                        <flux:navlist.group heading="Vouchers" expandable :expanded="request()->routeIs('journals.*')">
                            <flux:navlist.item href="{{ route('journals.manage') }}" :current="request()->routeIs('journals.manage')" wire:navigate>All Vouchers</flux:navlist.item>
                            <flux:navlist.item href="{{ route('journals.create.receipt') }}" :current="request()->routeIs('journals.create.receipt')" wire:navigate>New Receipt</flux:navlist.item>
                            <flux:navlist.item href="{{ route('journals.create.payment') }}" :current="request()->routeIs('journals.create.payment')" wire:navigate>New Payment</flux:navlist.item>
                            <flux:navlist.item href="{{ route('journals.create.contra') }}" :current="request()->routeIs('journals.create.contra')" wire:navigate>New Contra</flux:navlist.item>
                            <flux:navlist.item href="{{ route('journals.create') }}" :current="request()->routeIs('journals.create')" wire:navigate>New Journal</flux:navlist.item>
                        </flux:navlist.group>
                    @endcanany

                    @canany(['ledgers.manage', 'account-groups.manage', 'master-groups.view'])
                        <flux:navlist.group heading="Chart of Accounts" expandable :expanded="request()->routeIs(['ledgers.*', 'account-groups.*', 'master-groups.*'])">
                            @can('ledgers.manage')
                                <flux:navlist.item href="{{ route('ledgers.manage') }}" :current="request()->routeIs('ledgers.manage')" wire:navigate>Ledgers</flux:navlist.item>
                            @endcan
                            @can('account-groups.manage')
                                <flux:navlist.item href="{{ route('account-groups.manage') }}" :current="request()->routeIs('account-groups.manage')" wire:navigate>Account Groups</flux:navlist.item>
                            @endcan
                            @can('master-groups.view')
                                <flux:navlist.item href="{{ route('master-groups.view') }}" :current="request()->routeIs('master-groups.view')" wire:navigate>Master Groups</flux:navlist.item>
                            @endcan
                        </flux:navlist.group>
                    @endcanany

                    @canany(['branches.manage', 'users.manage', 'roles.manage'])
                        <flux:navlist.group heading="Administration" expandable :expanded="request()->routeIs(['branches.*', 'users.*', 'roles.*'])">
                            @can('branches.manage')
                                <flux:navlist.item href="{{ route('branches.manage') }}" :current="request()->routeIs('branches.manage')" wire:navigate>Branches</flux:navlist.item>
                            @endcan
                            @can('users.manage')
                                <flux:navlist.item href="{{ route('users.manage') }}" :current="request()->routeIs('users.manage')" wire:navigate>Users</flux:navlist.item>
                            @endcan
                            @can('roles.manage')
                                <flux:navlist.item href="{{ route('roles.manage') }}" :current="request()->routeIs('roles.manage')" wire:navigate>Roles &amp; Permissions</flux:navlist.item>
                            @endcan
                        </flux:navlist.group>
                    @endcanany
                </flux:navlist>
            </flux:sidebar.nav>
        </flux:sidebar>

        <flux:header sticky class="border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-2 text-sm font-semibold text-zinc-900 lg:hidden dark:text-white" wire:navigate>
                <flux:icon name="building-storefront" class="size-5 shrink-0 text-zinc-700 dark:text-zinc-200" />
                <span class="truncate">{{ config('app.name') }}</span>
            </a>

            <flux:spacer />

            <flux:dropdown position="bottom" align="end">
                <flux:profile :name="auth()->user()->name" />
                <flux:menu>
                    <flux:menu.item disabled>{{ auth()->user()->email }}</flux:menu.item>
                    <flux:menu.separator />
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle">Log out</flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        <flux:main>
            <div class="w-full">
                @if (session('flash'))
                    <div x-data x-init="$dispatch('notify', {{ Js::from(session('flash')) }})"></div>
                @endif

                {{ $slot }}
            </div>
        </flux:main>

        <div
            x-data="{ show: false, message: '', type: 'success' }"
            x-on:notify.window="show = true, message = $event.detail.message, type = $event.detail.type, setTimeout(() => show = false, 4000)"
            x-show="show"
            x-transition
            x-cloak
            class="fixed bottom-4 right-4 left-4 z-50 sm:left-auto sm:w-96"
        >
            <div
                class="rounded-lg p-4 text-sm font-medium shadow-lg"
                :class="{
                    'bg-emerald-600 text-white': type === 'success',
                    'bg-red-600 text-white': type === 'error',
                    'bg-amber-500 text-white': type === 'warning',
                    'bg-zinc-800 text-white': type === 'info',
                }"
                x-text="message"
            ></div>
        </div>

        @livewireScripts
        @fluxScripts
    </body>
</html>
