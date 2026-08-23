<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Models\SalesOrder;
use App\Services\ProductionReportService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Sales Order')] class extends Component
{
    use AuthorizesAccess;

    public int $salesOrderId;

    public function mount(SalesOrder $salesOrder): void
    {
        $this->authorizePage('sales-orders.manage');
        $this->salesOrderId = $salesOrder->id;
    }

    public function with(ProductionReportService $service): array
    {
        $order = SalesOrder::with(['buyer', 'lc', 'productionUnit', 'items.style', 'items.color'])->findOrFail($this->salesOrderId);
        $wip = $service->wipByOrder($this->salesOrderId);

        return [
            'order' => $order,
            'wip' => $wip,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">{{ $order->order_no }}</flux:heading>
            <flux:subheading>{{ $order->buyerLabel() }}</flux:subheading>
        </div>
        <div class="flex gap-2">
            <flux:button variant="ghost" href="{{ route('sales-orders.manage') }}" wire:navigate>Back</flux:button>
            <flux:button variant="primary" icon="pencil" href="{{ route('sales-orders.edit', $order) }}" wire:navigate>Edit</flux:button>
        </div>
    </div>

    <flux:card class="flex flex-col gap-3">
        <div class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div><span class="text-zinc-500">Order Type:</span> <span class="font-medium">{{ $order->modalityLabel() }}</span></div>
            <div><span class="text-zinc-500">Unit / Factory:</span> <span class="font-medium">{{ $order->productionUnit?->name ?: '—' }}</span></div>
            <div><span class="text-zinc-500">Order Date:</span> <span class="font-medium">{{ $order->order_date->format('d-M-Y') }}</span></div>
            <div><span class="text-zinc-500">Ship Date:</span> <span class="font-medium">{{ $order->ship_date?->format('d-M-Y') ?: '—' }}</span></div>
            <div><span class="text-zinc-500">Status:</span>
                <flux:badge :color="['open' => 'zinc', 'in_production' => 'blue', 'shipped' => 'lime', 'closed' => 'emerald', 'cancelled' => 'red'][$order->status] ?? 'zinc'" size="sm">{{ $order->statusLabel() }}</flux:badge>
            </div>
            <div><span class="text-zinc-500">LC/TT:</span> <span class="font-medium">{{ $order->lc?->lc_no ?: '—' }}</span></div>
            <div><span class="text-zinc-500">US$ Rate:</span> <span class="font-medium">{{ $order->usd_rate ? number_format((float) $order->usd_rate, 2) : '—' }}</span></div>
            <div><span class="text-zinc-500">Total Qty:</span> <span class="font-medium">{{ number_format($order->totalQty()) }} pcs</span></div>
        </div>
        @if ($order->remarks)
            <div class="text-sm"><span class="text-zinc-500">Remarks:</span> {{ $order->remarks }}</div>
        @endif
    </flux:card>

    <flux:card class="flex flex-col gap-3">
        <flux:heading size="sm">Order Items</flux:heading>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                        <th class="py-2 pr-2">Style</th>
                        <th class="py-2 pr-2">Color</th>
                        <th class="py-2 pr-2">Description</th>
                        <th class="py-2 pr-2 text-right">Qty (pcs)</th>
                        <th class="py-2 pr-2 text-right">Unit Price (US$)</th>
                        <th class="py-2 pr-2 text-right">Value (US$)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr class="border-b border-zinc-100 dark:border-zinc-800">
                            <td class="py-2 pr-2">{{ $item->style->style_no }} — {{ $item->style->name }}</td>
                            <td class="py-2 pr-2">{{ $item->color?->name ?? '—' }}</td>
                            <td class="py-2 pr-2">{{ $item->description }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($item->order_qty) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format((float) $item->unit_price, 4) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($item->order_qty * (float) $item->unit_price, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </flux:card>

    <flux:heading size="lg">Production Progress</flux:heading>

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
                <table class="w-full min-w-[720px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Process</th>
                            <th class="py-2 pr-2 text-right">Done (pcs)</th>
                            <th class="py-2 pr-2 text-right">Reject</th>
                            <th class="py-2 pr-2 text-right">Missing</th>
                            <th class="py-2 pr-2 text-right">WIP in Stage</th>
                            <th class="py-2 pr-2 text-right">Balance</th>
                            <th class="py-2 pr-2 text-right">Cartons</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($itemWip['stages'] as $stage)
                            <tr class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pr-2 font-medium text-zinc-800 dark:text-white">{{ $stage['stage_name'] }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($stage['good']) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums {{ $stage['reject'] > 0 ? 'text-red-600' : '' }}">{{ number_format($stage['reject']) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums {{ $stage['missing'] > 0 ? 'text-amber-600' : '' }}">{{ number_format($stage['missing']) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($stage['wip']) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($stage['balance']) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ $stage['is_finished_goods'] ? number_format($stage['cartons']) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </flux:card>
    @endforeach
</div>
