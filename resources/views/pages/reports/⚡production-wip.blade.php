<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Models\SalesOrder;
use App\Services\ProductionReportService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Order WIP')] class extends Component
{
    use AuthorizesAccess;

    public ?int $order_id = null;

    public function mount(): void
    {
        $this->authorizePage('production.reports');
    }

    public function with(ProductionReportService $service): array
    {
        return [
            'orders' => SalesOrder::with('buyer')->latest('order_date')->latest('id')->get(['id', 'order_no', 'buyer_id']),
            'wip' => $this->order_id ? $service->wipByOrder($this->order_id) : null,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">Order WIP — Work in Progress</flux:heading>

    <flux:card>
        <flux:field class="max-w-md">
            <flux:label>Sales Order</flux:label>
            <flux:select wire:model.live="order_id">
                <flux:select.option value="">Select an order…</flux:select.option>
                @foreach ($orders as $o)
                    <flux:select.option value="{{ $o->id }}">{{ $o->order_no }} — {{ $o->buyerLabel() }}</flux:select.option>
                @endforeach
            </flux:select>
        </flux:field>
    </flux:card>

    @if ($wip)
        <flux:card class="flex flex-col gap-2">
            <div class="grid grid-cols-1 gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div><span class="text-zinc-500">Order:</span> <span class="font-medium">{{ $wip['order']->order_no }}</span></div>
                <div><span class="text-zinc-500">Buyer:</span> <span class="font-medium">{{ $wip['order']->buyerLabel() }}</span></div>
                <div><span class="text-zinc-500">Type:</span> <span class="font-medium">{{ $wip['order']->modalityLabel() }}</span></div>
                <div><span class="text-zinc-500">Ship Date:</span> <span class="font-medium">{{ $wip['order']->ship_date?->format('d-M-Y') ?: '—' }}</span></div>
            </div>
        </flux:card>

        @foreach ($wip['items'] as $itemWip)
            <flux:card class="flex flex-col gap-3">
                <flux:heading size="sm">
                    {{ $itemWip['item']->style->style_no }} — {{ $itemWip['item']->description }}
                    @if ($itemWip['item']->color)
                        <flux:badge size="sm" class="align-middle">{{ $itemWip['item']->color->name }}</flux:badge>
                    @endif
                    <span class="font-normal text-zinc-500">(Order qty: {{ number_format($itemWip['item']->order_qty) }} pcs)</span>
                </flux:heading>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-sm">
                        <thead>
                            <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                                <th class="py-2 pr-2">Process</th>
                                <th class="py-2 pr-2 text-right">Done (pcs)</th>
                                <th class="py-2 pr-2 text-right">Reject</th>
                                <th class="py-2 pr-2 text-right">Missing</th>
                                <th class="py-2 pr-2 text-right">WIP in Stage</th>
                                <th class="py-2 pr-2 text-right">Balance</th>
                                <th class="py-2 pr-2 text-right">Cartons</th>
                                <th class="py-2 pr-2">Progress</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($itemWip['stages'] as $stage)
                                @php
                                    $pct = $itemWip['item']->order_qty > 0 ? min(100, round($stage['good'] / $itemWip['item']->order_qty * 100)) : 0;
                                    $over = $stage['good'] > $itemWip['item']->order_qty;
                                @endphp
                                <tr class="border-b border-zinc-100 dark:border-zinc-800">
                                    <td class="py-2 pr-2 font-medium text-zinc-800 dark:text-white">{{ $stage['stage_name'] }}</td>
                                    <td class="py-2 pr-2 text-right tabular-nums">
                                        {{ number_format($stage['good']) }}
                                        @if ($over)
                                            <flux:badge color="red" size="sm">over</flux:badge>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-2 text-right tabular-nums {{ $stage['reject'] > 0 ? 'text-red-600' : '' }}">{{ number_format($stage['reject']) }}</td>
                                    <td class="py-2 pr-2 text-right tabular-nums {{ $stage['missing'] > 0 ? 'text-amber-600' : '' }}">{{ number_format($stage['missing']) }}</td>
                                    <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($stage['wip']) }}</td>
                                    <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($stage['balance']) }}</td>
                                    <td class="py-2 pr-2 text-right tabular-nums">{{ $stage['is_finished_goods'] ? number_format($stage['cartons']) : '—' }}</td>
                                    <td class="py-2 pr-2 min-w-32">
                                        <div class="flex items-center gap-2">
                                            <div class="h-2 flex-1 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                                                <div class="h-full rounded-full {{ $pct >= 100 ? 'bg-emerald-500' : 'bg-blue-500' }}" style="width: {{ $pct }}%"></div>
                                            </div>
                                            <span class="w-10 text-right text-xs tabular-nums text-zinc-500">{{ $pct }}%</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </flux:card>
        @endforeach
    @endif
</div>
