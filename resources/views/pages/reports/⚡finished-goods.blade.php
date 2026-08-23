<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Models\SalesOrder;
use App\Services\InventoryReportService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Finished Goods Stock')] class extends Component {
    use AuthorizesAccess;

    public ?int $order_id = null;

    public function mount(): void
    {
        $this->authorizePage('inventory.reports');
    }

    public function with(InventoryReportService $service): array
    {
        $rows = $service->finishedGoodsStock($this->order_id);

        return [
            'rows' => $rows,
            'orders' => SalesOrder::orderBy('order_no')->get(['id', 'order_no']),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Finished Goods Stock</flux:heading>
            <flux:subheading>Packed at the finished-goods stage vs shipped on challans.</flux:subheading>
        </div>
        <flux:select wire:model.live="order_id" class="max-w-56">
            <flux:select.option value="">All orders</flux:select.option>
            @foreach ($orders as $o)
                <flux:select.option value="{{ $o->id }}">{{ $o->order_no }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:card>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                        <th class="py-2 pr-2">Order</th>
                        <th class="py-2 pr-2">Buyer</th>
                        <th class="py-2 pr-2">Style / Item</th>
                        <th class="py-2 pr-2">Color</th>
                        <th class="py-2 pr-2 text-right">Order Qty</th>
                        <th class="py-2 pr-2 text-right">Packed</th>
                        <th class="py-2 pr-2 text-right">Shipped</th>
                        <th class="py-2 pr-2 text-right">FG in Hand</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr class="border-b border-zinc-100 dark:border-zinc-800">
                            <td class="py-2 pr-2 font-medium text-zinc-800 dark:text-white">{{ $row->order_no }}</td>
                            <td class="py-2 pr-2">{{ $row->buyer_name }}</td>
                            <td class="py-2 pr-2">{{ $row->style_no }} — {{ $row->description }}</td>
                            <td class="py-2 pr-2">{{ $row->color_name ?? '—' }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->order_qty) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->packed_qty) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->shipped_qty) }}</td>
                            <td class="py-2 pr-2 text-right font-semibold tabular-nums {{ $row->fg_stock < 0 ? 'text-red-600' : '' }}">{{ number_format($row->fg_stock) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-4 text-center text-zinc-500">No order items found.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($rows->isNotEmpty())
                    <tfoot>
                        <tr class="font-medium">
                            <td colspan="5" class="py-2 pr-2 text-right">Total</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($rows->sum('packed_qty')) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($rows->sum('shipped_qty')) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($rows->sum('fg_stock')) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </flux:card>
</div>
