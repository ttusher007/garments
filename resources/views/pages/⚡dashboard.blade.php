<?php

use App\Services\ProductionReportService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    public function with(ProductionReportService $service): array
    {
        $canSeeProduction = auth()->user()->hasPermissionTo('production.reports');

        return [
            'canSeeProduction' => $canSeeProduction,
            'todayByUnit' => $canSeeProduction ? $service->dailyByUnit(now()->toDateString()) : collect(),
            'monthMatrix' => $canSeeProduction ? $service->monthMatrix(now()->format('Y-m')) : null,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Welcome, {{ auth()->user()->name }}</flux:heading>
        <flux:subheading>{{ config('app.name') }} — {{ now()->format('l, d-M-Y') }}</flux:subheading>
    </div>

    @if ($canSeeProduction)
        <flux:card class="flex flex-col gap-3">
            <flux:heading size="sm">Today's Production by Unit</flux:heading>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[480px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Unit / Factory</th>
                            <th class="py-2 pr-2">Type</th>
                            <th class="py-2 pr-2 text-right">Good (pcs)</th>
                            <th class="py-2 pr-2 text-right">Reject</th>
                            <th class="py-2 pr-2 text-right">Missing</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($todayByUnit as $row)
                            <tr class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pr-2 font-medium text-zinc-800 dark:text-white">{{ $row->name }}</td>
                                <td class="py-2 pr-2">
                                    <flux:badge :color="$row->type === 'own' ? 'blue' : 'amber'" size="sm">{{ $row->type === 'own' ? 'Own' : 'Subcontract' }}</flux:badge>
                                </td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->good_qty) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums {{ $row->reject_qty > 0 ? 'text-red-600' : '' }}">{{ number_format($row->reject_qty) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums {{ $row->missing_qty > 0 ? 'text-amber-600' : '' }}">{{ number_format($row->missing_qty) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-4 text-center text-zinc-500">No production units defined yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($todayByUnit->isNotEmpty())
                        <tfoot>
                            <tr class="font-medium">
                                <td colspan="2" class="py-2 pr-2">Total</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($todayByUnit->sum('good_qty')) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($todayByUnit->sum('reject_qty')) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($todayByUnit->sum('missing_qty')) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </flux:card>

        <flux:card class="flex flex-col gap-3">
            <div class="flex items-center justify-between">
                <flux:heading size="sm">{{ now()->format('F Y') }} — Daily Production (Good pcs)</flux:heading>
                <flux:button size="sm" variant="ghost" href="{{ route('production.reports.progress') }}" wire:navigate>Full report</flux:button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs sm:text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="sticky left-0 bg-white py-2 pr-2 dark:bg-zinc-900">Unit</th>
                            @foreach ($monthMatrix['days'] as $day)
                                <th class="px-1 py-2 text-right {{ $day === now()->day ? 'text-blue-600' : '' }}">{{ $day }}</th>
                            @endforeach
                            <th class="py-2 pl-2 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($monthMatrix['rows'] as $row)
                            <tr class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="sticky left-0 whitespace-nowrap bg-white py-2 pr-2 font-medium text-zinc-800 dark:bg-zinc-900 dark:text-white">{{ $row['unit']->name }}</td>
                                @foreach ($monthMatrix['days'] as $day)
                                    <td class="px-1 py-2 text-right tabular-nums {{ $day === now()->day ? 'bg-blue-50 dark:bg-blue-950' : '' }}">
                                        {{ $row['cells'][$day] > 0 ? number_format($row['cells'][$day]) : '' }}
                                    </td>
                                @endforeach
                                <td class="py-2 pl-2 text-right font-semibold tabular-nums">{{ number_format($row['total']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($monthMatrix['days']) + 2 }}" class="py-4 text-center text-zinc-500">No production units defined yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </flux:card>
    @endif

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @can('production.entry')
            <flux:card class="flex flex-col gap-2">
                <flux:heading size="sm">Daily Production</flux:heading>
                <flux:text class="text-zinc-500">Enter today's cutting, sewing, finishing and packing output.</flux:text>
                <flux:button href="{{ route('production.entry') }}" variant="ghost" class="mt-auto self-start" wire:navigate>Open</flux:button>
            </flux:card>
        @endcan

        @can('sales-orders.manage')
            <flux:card class="flex flex-col gap-2">
                <flux:heading size="sm">Sales Orders</flux:heading>
                <flux:text class="text-zinc-500">Manage buyer orders across all production types.</flux:text>
                <flux:button href="{{ route('sales-orders.manage') }}" variant="ghost" class="mt-auto self-start" wire:navigate>Open</flux:button>
            </flux:card>
        @endcan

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
                <flux:heading size="sm">Financial Reports</flux:heading>
                <flux:text class="text-zinc-500">Profit &amp; Loss, Balance Sheet, Day Book and more.</flux:text>
                <flux:button href="{{ route('reports.pl') }}" variant="ghost" class="mt-auto self-start" wire:navigate>Open</flux:button>
            </flux:card>
        @endcan
    </div>
</div>
