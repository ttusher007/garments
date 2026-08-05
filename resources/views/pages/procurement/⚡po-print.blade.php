<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Models\PurchaseOrder;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Print Purchase Order')] class extends Component {
    use AuthorizesAccess;

    public PurchaseOrder $purchaseOrder;

    public function mount(PurchaseOrder $purchaseOrder): void
    {
        $this->authorizePage('purchase-orders.manage');
        $this->purchaseOrder = $purchaseOrder->load(['supplier', 'salesOrder', 'items.item', 'creator']);
    }
};
?>

<div class="mx-auto flex max-w-3xl flex-col gap-6">
    <div class="flex items-center justify-between print:hidden">
        <flux:button href="{{ route('purchase-orders.manage') }}" wire:navigate variant="ghost" icon="arrow-left">Back</flux:button>
        <flux:button variant="primary" icon="printer" onclick="window.print()">Print</flux:button>
    </div>

    <div class="rounded-lg border border-zinc-200 bg-white p-8 text-zinc-900 print:border-0 print:p-0 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white print:dark:bg-white print:dark:text-black">
        <div class="mb-6 text-center">
            <h1 class="text-2xl font-bold">{{ config('app.name') }}</h1>
            <p class="mt-1 text-lg font-semibold underline">PURCHASE ORDER</p>
        </div>

        <div class="mb-6 grid grid-cols-2 gap-4 text-sm">
            <div>
                <p class="font-semibold text-zinc-500">To (Supplier)</p>
                <p class="font-medium">{{ $purchaseOrder->supplier->name }}</p>
                @if ($purchaseOrder->supplier->address)<p>{{ $purchaseOrder->supplier->address }}</p>@endif
                @if ($purchaseOrder->supplier->contact_person)<p>Attn: {{ $purchaseOrder->supplier->contact_person }}</p>@endif
                @if ($purchaseOrder->supplier->phone)<p>{{ $purchaseOrder->supplier->phone }}</p>@endif
            </div>
            <div class="text-right">
                <p><span class="text-zinc-500">PO #:</span> <span class="font-semibold">{{ $purchaseOrder->po_no }}</span></p>
                <p><span class="text-zinc-500">Date:</span> {{ $purchaseOrder->order_date->format('d-M-Y') }}</p>
                @if ($purchaseOrder->expected_date)
                    <p><span class="text-zinc-500">Delivery by:</span> {{ $purchaseOrder->expected_date->format('d-M-Y') }}</p>
                @endif
                @if ($purchaseOrder->salesOrder)
                    <p><span class="text-zinc-500">Ref. Order:</span> {{ $purchaseOrder->salesOrder->order_no }}</p>
                @endif
                @if ($purchaseOrder->payment_terms)
                    <p><span class="text-zinc-500">Terms:</span> {{ $purchaseOrder->payment_terms }}</p>
                @endif
            </div>
        </div>

        <table class="mb-6 w-full border-collapse text-sm">
            <thead>
                <tr class="border-y-2 border-zinc-800 text-left dark:border-zinc-200">
                    <th class="py-2 pr-2">#</th>
                    <th class="py-2 pr-2">Item</th>
                    <th class="py-2 pr-2">Description</th>
                    <th class="py-2 pr-2 text-right">Qty</th>
                    <th class="py-2 pr-2">Unit</th>
                    <th class="py-2 pr-2 text-right">Rate (৳)</th>
                    <th class="py-2 text-right">Amount (৳)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($purchaseOrder->items as $line)
                    <tr class="border-b border-zinc-200 dark:border-zinc-700">
                        <td class="py-2 pr-2">{{ $loop->iteration }}</td>
                        <td class="py-2 pr-2 font-medium">{{ $line->item->name }}</td>
                        <td class="py-2 pr-2">{{ $line->description ?: '—' }}</td>
                        <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($line->qty, 2) }}</td>
                        <td class="py-2 pr-2">{{ $line->item->uom }}</td>
                        <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($line->rate, 2) }}</td>
                        <td class="py-2 text-right tabular-nums">{{ number_format($line->qty * $line->rate, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="border-t-2 border-zinc-800 font-semibold dark:border-zinc-200">
                    <td colspan="6" class="py-2 pr-2 text-right">Total</td>
                    <td class="py-2 text-right tabular-nums">৳ {{ number_format($purchaseOrder->totalValue(), 2) }}</td>
                </tr>
            </tfoot>
        </table>

        @if ($purchaseOrder->remarks)
            <p class="mb-6 text-sm"><span class="font-semibold">Remarks:</span> {{ $purchaseOrder->remarks }}</p>
        @endif

        <div class="mt-16 grid grid-cols-2 gap-8 text-sm">
            <div class="border-t border-zinc-400 pt-2 text-center">Prepared by{{ $purchaseOrder->creator ? ' — '.$purchaseOrder->creator->name : '' }}</div>
            <div class="border-t border-zinc-400 pt-2 text-center">Authorised Signature</div>
        </div>
    </div>
</div>
