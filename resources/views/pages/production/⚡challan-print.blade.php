<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Models\DeliveryChallan;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Print Challan')] class extends Component {
    use AuthorizesAccess;

    public DeliveryChallan $deliveryChallan;

    public function mount(DeliveryChallan $deliveryChallan): void
    {
        $this->authorizePage('delivery-challans.manage');
        $this->deliveryChallan = $deliveryChallan->load(['salesOrder.buyer', 'buyer', 'items.orderItem.style', 'items.orderItem.color', 'creator']);
    }
};
?>

<div class="mx-auto flex max-w-3xl flex-col gap-6">
    <div class="flex items-center justify-between print:hidden">
        <flux:button href="{{ route('delivery-challans.manage') }}" wire:navigate variant="ghost" icon="arrow-left">Back</flux:button>
        <flux:button variant="primary" icon="printer" onclick="window.print()">Print</flux:button>
    </div>

    <div class="rounded-lg border border-zinc-200 bg-white p-8 text-zinc-900 print:border-0 print:p-0 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white print:dark:bg-white print:dark:text-black">
        <div class="mb-6 text-center">
            <h1 class="text-2xl font-bold">{{ config('app.name') }}</h1>
            <p class="mt-1 text-lg font-semibold underline">DELIVERY CHALLAN</p>
        </div>

        <div class="mb-6 grid grid-cols-2 gap-4 text-sm">
            <div>
                <p class="font-semibold text-zinc-500">Deliver To</p>
                <p class="font-medium">{{ $deliveryChallan->effectiveBuyer()?->name ?? '—' }}</p>
                @if ($deliveryChallan->destination)<p>{{ $deliveryChallan->destination }}</p>@endif
            </div>
            <div class="text-right">
                <p><span class="text-zinc-500">Challan #:</span> <span class="font-semibold">{{ $deliveryChallan->challan_no }}</span></p>
                <p><span class="text-zinc-500">Date:</span> {{ $deliveryChallan->date->format('d-M-Y') }}</p>
                <p><span class="text-zinc-500">Order:</span> {{ $deliveryChallan->salesOrder->order_no }}</p>
                @if ($deliveryChallan->vehicle_no)
                    <p><span class="text-zinc-500">Vehicle:</span> {{ $deliveryChallan->vehicle_no }}</p>
                @endif
            </div>
        </div>

        <table class="mb-6 w-full border-collapse text-sm">
            <thead>
                <tr class="border-y-2 border-zinc-800 text-left dark:border-zinc-200">
                    <th class="py-2 pr-2">#</th>
                    <th class="py-2 pr-2">Style</th>
                    <th class="py-2 pr-2">Description</th>
                    <th class="py-2 pr-2">Color</th>
                    <th class="py-2 pr-2 text-right">Cartons</th>
                    <th class="py-2 text-right">Qty (pcs)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($deliveryChallan->items as $line)
                    <tr class="border-b border-zinc-200 dark:border-zinc-700">
                        <td class="py-2 pr-2">{{ $loop->iteration }}</td>
                        <td class="py-2 pr-2 font-medium">{{ $line->orderItem->style->style_no }}</td>
                        <td class="py-2 pr-2">{{ $line->orderItem->description }}</td>
                        <td class="py-2 pr-2">{{ $line->orderItem->color?->name ?? '—' }}</td>
                        <td class="py-2 pr-2 text-right tabular-nums">{{ $line->cartons ? number_format($line->cartons) : '—' }}</td>
                        <td class="py-2 text-right tabular-nums">{{ number_format($line->qty) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="border-t-2 border-zinc-800 font-semibold dark:border-zinc-200">
                    <td colspan="4" class="py-2 pr-2 text-right">Total</td>
                    <td class="py-2 pr-2 text-right tabular-nums">{{ $deliveryChallan->items->sum('cartons') ? number_format($deliveryChallan->items->sum('cartons')) : '—' }}</td>
                    <td class="py-2 text-right tabular-nums">{{ number_format($deliveryChallan->totalQty()) }}</td>
                </tr>
            </tfoot>
        </table>

        @if ($deliveryChallan->remarks)
            <p class="mb-6 text-sm"><span class="font-semibold">Remarks:</span> {{ $deliveryChallan->remarks }}</p>
        @endif

        <div class="mt-16 grid grid-cols-3 gap-8 text-sm">
            <div class="border-t border-zinc-400 pt-2 text-center">Prepared by</div>
            <div class="border-t border-zinc-400 pt-2 text-center">Driver / Carrier</div>
            <div class="border-t border-zinc-400 pt-2 text-center">Received by</div>
        </div>
    </div>
</div>
