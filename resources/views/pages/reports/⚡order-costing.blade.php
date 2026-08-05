<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Services\OrderCostingService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Order Costing')] class extends Component {
    use AuthorizesAccess;

    public ?int $order_id = null;

    public function mount(): void
    {
        $this->authorizePage('order-costing.reports');
    }

    public function with(OrderCostingService $service): array
    {
        return [
            'rows' => $this->order_id ? collect() : $service->summary(),
            'detail' => $this->order_id ? $service->detail($this->order_id) : null,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Order Costing &amp; Profitability</flux:heading>
        <flux:subheading>Shipped revenue vs material issued and subcontract charges — a gross-margin view. Overheads stay in the accounting P&amp;L.</flux:subheading>
    </div>

    @if (! $detail)
        <flux:card>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[880px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Order</th>
                            <th class="py-2 pr-2">Buyer</th>
                            <th class="py-2 pr-2 text-right">Order Qty</th>
                            <th class="py-2 pr-2 text-right">Order Value (US$)</th>
                            <th class="py-2 pr-2 text-right">Shipped</th>
                            <th class="py-2 pr-2 text-right">Revenue (৳)</th>
                            <th class="py-2 pr-2 text-right">Cost (৳)</th>
                            <th class="py-2 pr-2 text-right">Gross Profit (৳)</th>
                            <th class="py-2 pr-2 text-right">Margin</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pr-2 font-medium text-zinc-800 dark:text-white">{{ $row->order_no }}</td>
                                <td class="py-2 pr-2">{{ $row->buyer_name }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->order_qty) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->order_value_usd, 2) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->shipped_qty) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">
                                    {{ $row->shipped_revenue_bdt !== null ? number_format($row->shipped_revenue_bdt, 2) : 'set US$ rate' }}
                                </td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->total_cost, 2) }}</td>
                                <td class="py-2 pr-2 text-right font-semibold tabular-nums {{ ($row->gross_profit_bdt ?? 0) < 0 ? 'text-red-600' : 'text-emerald-600' }}">
                                    {{ $row->gross_profit_bdt !== null ? number_format($row->gross_profit_bdt, 2) : '—' }}
                                </td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ $row->margin_pct !== null ? $row->margin_pct.'%' : '—' }}</td>
                                <td class="py-2 text-right">
                                    <flux:button size="sm" variant="ghost" wire:click="$set('order_id', {{ $row->order_id }})">Details</flux:button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="py-4 text-center text-zinc-500">No orders found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </flux:card>
    @else
        <flux:button variant="ghost" icon="arrow-left" wire:click="$set('order_id', null)" class="self-start">All orders</flux:button>

        <flux:card class="flex flex-col gap-2">
            <div class="grid grid-cols-1 gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div><span class="text-zinc-500">Order:</span> <span class="font-medium">{{ $detail['order']->order_no }}</span></div>
                <div><span class="text-zinc-500">Buyer:</span> <span class="font-medium">{{ $detail['order']->buyerLabel() }}</span></div>
                <div><span class="text-zinc-500">Type:</span> <span class="font-medium">{{ $detail['order']->modalityLabel() }}</span></div>
                <div><span class="text-zinc-500">US$ rate:</span> <span class="font-medium">{{ $detail['summary']->usd_rate !== null ? '৳ '.number_format($detail['summary']->usd_rate, 2) : 'not set (edit the order)' }}</span></div>
            </div>
        </flux:card>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <flux:card class="flex flex-col gap-1">
                <flux:text class="text-sm text-zinc-500">Shipped Revenue</flux:text>
                <flux:heading size="lg">US$ {{ number_format($detail['summary']->shipped_revenue_usd, 2) }}</flux:heading>
                @if ($detail['summary']->shipped_revenue_bdt !== null)
                    <flux:text class="text-sm text-zinc-500">৳ {{ number_format($detail['summary']->shipped_revenue_bdt, 2) }}</flux:text>
                @endif
            </flux:card>
            <flux:card class="flex flex-col gap-1">
                <flux:text class="text-sm text-zinc-500">Material Cost</flux:text>
                <flux:heading size="lg">৳ {{ number_format($detail['summary']->material_cost, 2) }}</flux:heading>
            </flux:card>
            <flux:card class="flex flex-col gap-1">
                <flux:text class="text-sm text-zinc-500">Subcontract Cost</flux:text>
                <flux:heading size="lg">৳ {{ number_format($detail['summary']->subcontract_cost, 2) }}</flux:heading>
                @if ($detail['summary']->subcontract_qty > 0)
                    <flux:text class="text-sm text-zinc-500">{{ number_format($detail['summary']->subcontract_qty) }} pcs delivered</flux:text>
                @endif
            </flux:card>
            <flux:card class="flex flex-col gap-1">
                <flux:text class="text-sm text-zinc-500">Gross Profit</flux:text>
                <flux:heading size="lg" class="{{ ($detail['summary']->gross_profit_bdt ?? 0) < 0 ? 'text-red-600' : 'text-emerald-600' }}">
                    {{ $detail['summary']->gross_profit_bdt !== null ? '৳ '.number_format($detail['summary']->gross_profit_bdt, 2) : '—' }}
                </flux:heading>
                @if ($detail['summary']->margin_pct !== null)
                    <flux:text class="text-sm text-zinc-500">{{ $detail['summary']->margin_pct }}% margin</flux:text>
                @endif
            </flux:card>
        </div>

        <flux:card class="flex flex-col gap-3">
            <flux:heading size="sm">Material Issued to This Order</flux:heading>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Item</th>
                            <th class="py-2 pr-2 text-right">Qty</th>
                            <th class="py-2 pr-2">Unit</th>
                            <th class="py-2 pr-2 text-right">Avg Rate (৳)</th>
                            <th class="py-2 pr-2 text-right">Amount (৳)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($detail['material_lines'] as $line)
                            <tr class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pr-2 font-medium text-zinc-800 dark:text-white">{{ $line->name }} <span class="text-zinc-400">({{ $line->code }})</span></td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($line->qty, 2) }}</td>
                                <td class="py-2 pr-2">{{ $line->uom }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($line->avg_rate, 2) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($line->amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-4 text-center text-zinc-500">No material issued to this order yet. Use Stock Entry → Issue and pick this order.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($detail['material_lines']->isNotEmpty())
                        <tfoot>
                            <tr class="font-medium">
                                <td colspan="4" class="py-2 pr-2 text-right">Total material</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($detail['material_lines']->sum('amount'), 2) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </flux:card>
    @endif
</div>
