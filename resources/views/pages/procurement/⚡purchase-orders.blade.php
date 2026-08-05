<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Purchase Orders')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public string $search = '';
    public string $status = '';
    public ?int $supplier_id = null;

    public function mount(): void
    {
        $this->authorizePage('purchase-orders.manage');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSupplierId(): void
    {
        $this->resetPage();
    }

    public function delete(int $id): void
    {
        $po = PurchaseOrder::findOrFail($id);

        if (\App\Models\InventoryTransaction::whereIn('purchase_order_item_id', $po->items()->select('id'))->exists()) {
            $this->notify('Cannot delete a PO that already has stock receipts. Cancel it instead.', 'error');

            return;
        }

        $po->delete();
        $this->notify('Purchase order deleted.');
    }

    public function with(): array
    {
        return [
            'pos' => PurchaseOrder::query()
                ->with(['supplier', 'items', 'salesOrder'])
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('po_no', 'like', "%{$this->search}%")
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$this->search}%"))))
                ->when($this->status, fn ($q, $v) => $q->where('status', $v))
                ->when($this->supplier_id, fn ($q, $v) => $q->where('supplier_id', $v))
                ->latest('order_date')
                ->latest('id')
                ->paginate(10),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Purchase Orders</flux:heading>
        <flux:button variant="primary" icon="plus" href="{{ route('purchase-orders.create') }}" wire:navigate class="w-full sm:w-auto">New PO</flux:button>
    </div>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <flux:input wire:model.live.debounce.300ms="search" placeholder="Search PO #, supplier…" icon="magnifying-glass" />
        <flux:select wire:model.live="supplier_id">
            <flux:select.option value="">All suppliers</flux:select.option>
            @foreach ($suppliers as $s)
                <flux:select.option value="{{ $s->id }}">{{ $s->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="status">
            <flux:select.option value="">All statuses</flux:select.option>
            @foreach (\App\Models\PurchaseOrder::STATUSES as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$pos">
        <flux:table.columns>
            <flux:table.column>PO #</flux:table.column>
            <flux:table.column>Supplier</flux:table.column>
            <flux:table.column>Date</flux:table.column>
            <flux:table.column>For Order</flux:table.column>
            <flux:table.column class="text-right">Value (৳)</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($pos as $po)
                <flux:table.row wire:key="po-{{ $po->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $po->po_no }}</flux:table.cell>
                    <flux:table.cell>{{ $po->supplier->name }}</flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">{{ $po->order_date->format('d-M-Y') }}</flux:table.cell>
                    <flux:table.cell>{{ $po->salesOrder?->order_no ?: '—' }}</flux:table.cell>
                    <flux:table.cell class="text-right tabular-nums">{{ number_format($po->totalValue(), 2) }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="['draft' => 'zinc', 'issued' => 'blue', 'partially_received' => 'amber', 'received' => 'lime', 'cancelled' => 'red'][$po->status] ?? 'zinc'" size="sm">{{ $po->statusLabel() }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="printer" href="{{ route('purchase-orders.print', $po) }}" wire:navigate aria-label="Print" />
                            <flux:button size="sm" variant="ghost" icon="pencil" href="{{ route('purchase-orders.edit', $po) }}" wire:navigate aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $po->id }})" wire:confirm="Delete this purchase order?" aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7" class="text-center text-zinc-500">No purchase orders found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
