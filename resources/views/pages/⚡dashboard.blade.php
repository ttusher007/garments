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
            'todayByUnitStage' => $canSeeProduction ? $service->dailyByUnitAndStage(now()->toDateString()) : collect(),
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
            <flux:heading size="sm">Today's Production — Unit &amp; Process</flux:heading>
            <flux:text class="text-xs text-zinc-400">Unit totals count Sewing output only, since a piece is otherwise counted again at every later stage.</flux:text>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[480px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Unit / Process</th>
                            <th class="py-2 pr-2">Type</th>
                            <th class="py-2 pr-2 text-right">Good (pcs)</th>
                            <th class="py-2 pr-2 text-right">Reject</th>
                            <th class="py-2 pr-2 text-right">Missing</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($todayByUnitStage as $group)
                            <tr class="border-b border-zinc-100 bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-800/50">
                                <td class="py-2 pr-2 font-medium text-zinc-800 dark:text-white">{{ $group['unit']->name }}</td>
                                <td class="py-2 pr-2">
                                    <flux:badge :color="$group['unit']->type === 'own' ? 'blue' : 'amber'" size="sm">{{ $group['unit']->type === 'own' ? 'Own' : 'Subcontract' }}</flux:badge>
                                </td>
                                <td class="py-2 pr-2 text-right font-medium tabular-nums">{{ number_format($group['good_qty']) }}</td>
                                <td class="py-2 pr-2 text-right font-medium tabular-nums {{ $group['reject_qty'] > 0 ? 'text-red-600' : '' }}">{{ number_format($group['reject_qty']) }}</td>
                                <td class="py-2 pr-2 text-right font-medium tabular-nums {{ $group['missing_qty'] > 0 ? 'text-amber-600' : '' }}">{{ number_format($group['missing_qty']) }}</td>
                            </tr>
                            @forelse ($group['stages'] as $stage)
                                <tr class="border-b border-zinc-100 text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
                                    <td class="py-1.5 pr-2 pl-6">{{ $stage->stage_name }}</td>
                                    <td></td>
                                    <td class="py-1.5 pr-2 text-right tabular-nums">{{ number_format($stage->good_qty) }}</td>
                                    <td class="py-1.5 pr-2 text-right tabular-nums {{ $stage->reject_qty > 0 ? 'text-red-600' : '' }}">{{ number_format($stage->reject_qty) }}</td>
                                    <td class="py-1.5 pr-2 text-right tabular-nums {{ $stage->missing_qty > 0 ? 'text-amber-600' : '' }}">{{ number_format($stage->missing_qty) }}</td>
                                </tr>
                            @empty
                                <tr class="border-b border-zinc-100 dark:border-zinc-800">
                                    <td colspan="5" class="py-1.5 pr-2 pl-6 text-xs text-zinc-400">No entries yet today.</td>
                                </tr>
                            @endforelse
                        @empty
                            <tr>
                                <td colspan="5" class="py-4 text-center text-zinc-500">No production units defined yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($todayByUnitStage->isNotEmpty())
                        <tfoot>
                            <tr class="font-medium">
                                <td colspan="2" class="py-2 pr-2">Total</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($todayByUnitStage->sum('good_qty')) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($todayByUnitStage->sum('reject_qty')) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($todayByUnitStage->sum('missing_qty')) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </flux:card>

        <flux:card class="flex flex-col gap-3">
            <div class="flex items-center justify-between">
                <flux:heading size="sm">{{ now()->format('F Y') }} — Daily Production (Sewing, Good pcs)</flux:heading>
                <flux:button size="sm" variant="ghost" href="{{ route('production.reports.progress') }}" wire:navigate>Full report</flux:button>
            </div>
            <flux:text class="text-xs text-zinc-400">Click a unit to see its process-wise sum for the month.</flux:text>

            <div class="overflow-x-auto" x-data="{ open: {} }">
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
                            @php $unitId = $row['unit']->id; @endphp
                            <tr
                                class="cursor-pointer border-b border-zinc-100 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800/50"
                                @click="open[{{ $unitId }}] = !open[{{ $unitId }}]"
                            >
                                <td class="sticky left-0 whitespace-nowrap bg-white py-2 pr-2 font-medium text-zinc-800 dark:bg-zinc-900 dark:text-white">
                                    <span class="inline-flex items-center gap-1">
                                        <flux:icon.chevron-right class="size-3 shrink-0 transition-transform" x-bind:class="open[{{ $unitId }}] ? 'rotate-90' : ''" />
                                        {{ $row['unit']->name }}
                                    </span>
                                </td>
                                @foreach ($monthMatrix['days'] as $day)
                                    <td class="px-1 py-2 text-right tabular-nums {{ $day === now()->day ? 'bg-blue-50 dark:bg-blue-950' : '' }}">
                                        {{ $row['cells'][$day] > 0 ? number_format($row['cells'][$day]) : '' }}
                                    </td>
                                @endforeach
                                <td class="py-2 pl-2 text-right font-semibold tabular-nums">{{ number_format($row['total']) }}</td>
                            </tr>
                            <tr x-show="open[{{ $unitId }}]" x-cloak>
                                <td class="sticky left-0 bg-white py-0 dark:bg-zinc-900" colspan="1"></td>
                                <td class="bg-zinc-50 py-2 dark:bg-zinc-800/50" colspan="{{ count($monthMatrix['days']) + 1 }}">
                                    <div class="flex flex-col gap-1 px-2">
                                        @forelse ($row['stages'] as $stage)
                                            <div class="flex items-center gap-4 text-zinc-600 dark:text-zinc-400">
                                                <span class="w-32 shrink-0">{{ $stage->stage_name }}</span>
                                                <span class="flex gap-3 tabular-nums">
                                                    <span>Good {{ number_format($stage->good_qty) }}</span>
                                                    <span class="{{ $stage->reject_qty > 0 ? 'text-red-600' : '' }}">Reject {{ number_format($stage->reject_qty) }}</span>
                                                    <span class="{{ $stage->missing_qty > 0 ? 'text-amber-600' : '' }}">Missing {{ number_format($stage->missing_qty) }}</span>
                                                </span>
                                            </div>
                                        @empty
                                            <span class="text-zinc-400">No entries yet this month.</span>
                                        @endforelse
                                    </div>
                                </td>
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
