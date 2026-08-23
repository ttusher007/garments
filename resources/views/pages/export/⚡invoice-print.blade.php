<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Models\CommercialInvoice;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Print Invoice')] class extends Component {
    use AuthorizesAccess;

    public CommercialInvoice $commercialInvoice;

    public function mount(CommercialInvoice $commercialInvoice): void
    {
        $this->authorizePage('export-docs.manage');
        $this->commercialInvoice = $commercialInvoice->load([
            'buyer', 'lc', 'challans.salesOrder', 'challans.items.orderItem.style', 'challans.items.orderItem.color', 'creator',
        ]);
    }

    public function with(): array
    {
        // One line per order item across all bundled challans.
        $lines = $this->commercialInvoice->challans
            ->flatMap->items
            ->groupBy('sales_order_item_id')
            ->map(fn ($group) => (object) [
                'style_no' => $group->first()->orderItem->style->style_no,
                'description' => $group->first()->orderItem->description,
                'color' => $group->first()->orderItem->color?->name,
                'order_no' => $group->first()->orderItem->order->order_no,
                'qty' => (int) $group->sum('qty'),
                'cartons' => (int) $group->sum('cartons'),
                'unit_price' => (float) $group->first()->orderItem->unit_price,
            ])
            ->values();

        return ['lines' => $lines];
    }
};
?>

<div class="mx-auto flex max-w-3xl flex-col gap-6">
    <div class="flex items-center justify-between print:hidden">
        <flux:button href="{{ route('export-docs.invoices') }}" wire:navigate variant="ghost" icon="arrow-left">Back</flux:button>
        <flux:button variant="primary" icon="printer" onclick="window.print()">Print</flux:button>
    </div>

    <div class="rounded-lg border border-zinc-200 bg-white p-8 text-zinc-900 print:border-0 print:p-0 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white print:dark:bg-white print:dark:text-black">
        <div class="mb-6 text-center">
            <h1 class="text-2xl font-bold">{{ config('app.name') }}</h1>
            <p class="mt-1 text-lg font-semibold underline">COMMERCIAL INVOICE</p>
        </div>

        <div class="mb-6 grid grid-cols-2 gap-4 text-sm">
            <div>
                <p class="font-semibold text-zinc-500">Buyer / Consignee</p>
                <p class="font-medium">{{ $commercialInvoice->buyer->name }}</p>
                @if ($commercialInvoice->buyer->address)<p>{{ $commercialInvoice->buyer->address }}</p>@endif
                @if ($commercialInvoice->buyer->country)<p>{{ $commercialInvoice->buyer->country }}</p>@endif
            </div>
            <div class="text-right">
                <p><span class="text-zinc-500">Invoice #:</span> <span class="font-semibold">{{ $commercialInvoice->invoice_no }}</span></p>
                <p><span class="text-zinc-500">Date:</span> {{ $commercialInvoice->date->format('d-M-Y') }}</p>
                @if ($commercialInvoice->lc)
                    <p><span class="text-zinc-500">LC/TT #:</span> {{ $commercialInvoice->lc->lc_no }}</p>
                    @if ($commercialInvoice->lc->bank)<p><span class="text-zinc-500">Bank:</span> {{ $commercialInvoice->lc->bank }}</p>@endif
                @endif
                @if ($commercialInvoice->incoterm)
                    <p><span class="text-zinc-500">Terms:</span> {{ $commercialInvoice->incoterm }}</p>
                @endif
                @if ($commercialInvoice->port_of_loading || $commercialInvoice->port_of_discharge)
                    <p><span class="text-zinc-500">From/To:</span> {{ $commercialInvoice->port_of_loading ?: '—' }} → {{ $commercialInvoice->port_of_discharge ?: '—' }}</p>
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
                    <th class="py-2 pr-2">Order</th>
                    <th class="py-2 pr-2 text-right">Cartons</th>
                    <th class="py-2 pr-2 text-right">Qty (pcs)</th>
                    <th class="py-2 pr-2 text-right">Unit Price (US$)</th>
                    <th class="py-2 text-right">Amount (US$)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr class="border-b border-zinc-200 dark:border-zinc-700">
                        <td class="py-2 pr-2">{{ $loop->iteration }}</td>
                        <td class="py-2 pr-2 font-medium">{{ $line->style_no }}</td>
                        <td class="py-2 pr-2">{{ $line->description }}</td>
                        <td class="py-2 pr-2">{{ $line->color ?? '—' }}</td>
                        <td class="py-2 pr-2">{{ $line->order_no }}</td>
                        <td class="py-2 pr-2 text-right tabular-nums">{{ $line->cartons ? number_format($line->cartons) : '—' }}</td>
                        <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($line->qty) }}</td>
                        <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($line->unit_price, 4) }}</td>
                        <td class="py-2 text-right tabular-nums">{{ number_format($line->qty * $line->unit_price, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="border-t-2 border-zinc-800 font-semibold dark:border-zinc-200">
                    <td colspan="6" class="py-2 pr-2 text-right">Total</td>
                    <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($commercialInvoice->totalQty()) }}</td>
                    <td></td>
                    <td class="py-2 text-right tabular-nums">US$ {{ number_format($commercialInvoice->totalUsd(), 2) }}</td>
                </tr>
            </tfoot>
        </table>

        <p class="mb-2 text-sm"><span class="font-semibold">Challans:</span> {{ $commercialInvoice->challans->pluck('challan_no')->implode(', ') }}</p>
        @if ($commercialInvoice->remarks)
            <p class="mb-6 text-sm"><span class="font-semibold">Remarks:</span> {{ $commercialInvoice->remarks }}</p>
        @endif

        <div class="mt-16 grid grid-cols-2 gap-8 text-sm">
            <div class="border-t border-zinc-400 pt-2 text-center">Prepared by{{ $commercialInvoice->creator ? ' — '.$commercialInvoice->creator->name : '' }}</div>
            <div class="border-t border-zinc-400 pt-2 text-center">Authorised Signature</div>
        </div>
    </div>
</div>
