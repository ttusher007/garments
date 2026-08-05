<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    //
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Welcome, {{ auth()->user()->name }}</flux:heading>
        <flux:subheading>{{ config('app.name') }} — accounting &amp; administration</flux:subheading>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @can('ledgers.manage')
            <flux:card class="flex flex-col gap-2">
                <flux:heading size="sm">Ledgers</flux:heading>
                <flux:text class="text-zinc-500">Manage the chart of accounts and posting ledgers.</flux:text>
                <flux:button href="{{ route('ledgers.manage') }}" variant="ghost" class="mt-auto self-start" wire:navigate>Open</flux:button>
            </flux:card>
        @endcan

        @can('journals.manage')
            <flux:card class="flex flex-col gap-2">
                <flux:heading size="sm">Vouchers</flux:heading>
                <flux:text class="text-zinc-500">Record receipts, payments, contra and journal entries.</flux:text>
                <flux:button href="{{ route('journals.manage') }}" variant="ghost" class="mt-auto self-start" wire:navigate>Open</flux:button>
            </flux:card>
        @endcan

        @can('accounts.reports')
            <flux:card class="flex flex-col gap-2">
                <flux:heading size="sm">Reports</flux:heading>
                <flux:text class="text-zinc-500">Profit &amp; Loss, Balance Sheet, Day Book and more.</flux:text>
                <flux:button href="{{ route('reports.pl') }}" variant="ghost" class="mt-auto self-start" wire:navigate>Open</flux:button>
            </flux:card>
        @endcan
    </div>
</div>
