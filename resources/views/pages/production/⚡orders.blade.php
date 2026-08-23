<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Buyer;
use App\Models\ProductionEntry;
use App\Models\SalesOrder;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Sales Orders')] class extends Component
{
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public string $search = '';

    public string $status = '';

    public string $modality = '';

    public ?int $buyer_id = null;

    public function mount(): void
    {
        $this->authorizePage('sales-orders.manage');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedModality(): void
    {
        $this->resetPage();
    }

    public function updatedBuyerId(): void
    {
        $this->resetPage();
    }

    public function delete(int $id): void
    {
        $order = SalesOrder::findOrFail($id);

        if (ProductionEntry::whereIn('sales_order_item_id', $order->items()->select('id'))->exists()) {
            $this->notify('Cannot delete an order that already has production entries. Cancel it instead.', 'error');

            return;
        }

        $order->delete();
        $this->notify('Order deleted.');
    }

    public function with(): array
    {
        return [
            'orders' => SalesOrder::query()
                ->with(['buyer', 'productionUnit', 'items'])
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('order_no', 'like', "%{$this->search}%")
                    ->orWhereHas('buyer', fn ($b) => $b->where('name', 'like', "%{$this->search}%"))
                    ->orWhereHas('items.style', fn ($s) => $s->where('style_no', 'like', "%{$this->search}%")
                        ->orWhere('name', 'like', "%{$this->search}%"))))
                ->when($this->status, fn ($q, $v) => $q->where('status', $v))
                ->when($this->modality, fn ($q, $v) => $q->where('modality', $v))
                ->when($this->buyer_id, fn ($q, $v) => $q->where('buyer_id', $v))
                ->latest('order_date')
                ->latest('id')
                ->paginate(10),
            'buyers' => Buyer::orderBy('name')->get(['id', 'name']),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Sales Orders</flux:heading>
        <flux:button variant="primary" icon="plus" href="{{ route('sales-orders.create') }}" wire:navigate class="w-full sm:w-auto">New Order</flux:button>
    </div>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <flux:input wire:model.live.debounce.300ms="search" placeholder="Search order #, buyer, style…" icon="magnifying-glass" />
        <flux:select wire:model.live="buyer_id">
            <flux:select.option value="">All buyers</flux:select.option>
            @foreach ($buyers as $b)
                <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="modality">
            <flux:select.option value="">All order types</flux:select.option>
            @foreach (\App\Models\SalesOrder::MODALITIES as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="status">
            <flux:select.option value="">All statuses</flux:select.option>
            @foreach (\App\Models\SalesOrder::STATUSES as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$orders">
        <flux:table.columns>
            <flux:table.column>Order #</flux:table.column>
            <flux:table.column>Buyer</flux:table.column>
            <flux:table.column>Type</flux:table.column>
            <flux:table.column>Styles</flux:table.column>
            <flux:table.column class="text-right">Qty (pcs)</flux:table.column>
            <flux:table.column>Ship Date</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($orders as $order)
                <flux:table.row wire:key="order-{{ $order->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $order->order_no }}</flux:table.cell>
                    <flux:table.cell>
                        {{ $order->buyerLabel() }}
                        @if ($order->isStockOrder())
                            <flux:badge color="purple" size="sm">Stock</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="['own' => 'blue', 'sewing_sub' => 'amber', 'complete_sub' => 'purple'][$order->modality] ?? 'zinc'" size="sm">{{ $order->modalityLabel() }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>{{ $order->items->count() }}</flux:table.cell>
                    <flux:table.cell class="text-right tabular-nums">{{ number_format($order->totalQty()) }}</flux:table.cell>
                    <flux:table.cell>{{ $order->ship_date?->format('d-M-Y') ?: '—' }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="['open' => 'zinc', 'in_production' => 'blue', 'shipped' => 'lime', 'closed' => 'emerald', 'cancelled' => 'red'][$order->status] ?? 'zinc'" size="sm">{{ $order->statusLabel() }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="eye" href="{{ route('sales-orders.show', $order) }}" wire:navigate aria-label="Show" />
                            <flux:button size="sm" variant="ghost" icon="pencil" href="{{ route('sales-orders.edit', $order) }}" wire:navigate aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $order->id }})" wire:confirm="Delete this order?" aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="8" class="text-center text-zinc-500">No orders found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
