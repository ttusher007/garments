<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\DeliveryChallan;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Delivery Challans')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public string $search = '';

    public function mount(): void
    {
        $this->authorizePage('delivery-challans.manage');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function delete(int $id): void
    {
        DeliveryChallan::findOrFail($id)->delete();
        app(\App\Services\AccountingIntegrationService::class)
            ->removeForSource(\App\Services\AccountingIntegrationService::SOURCE_CHALLAN, $id);
        $this->notify('Challan deleted. The shipped quantity has returned to finished-goods stock.');
    }

    public function with(): array
    {
        return [
            'challans' => DeliveryChallan::query()
                ->with(['salesOrder.buyer', 'buyer', 'items'])
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('challan_no', 'like', "%{$this->search}%")
                    ->orWhereHas('salesOrder', fn ($s) => $s->where('order_no', 'like', "%{$this->search}%"))
                    ->orWhereHas('salesOrder.buyer', fn ($b) => $b->where('name', 'like', "%{$this->search}%"))))
                ->latest('date')
                ->latest('id')
                ->paginate(10),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Delivery Challans</flux:heading>
        <flux:button variant="primary" icon="plus" href="{{ route('delivery-challans.create') }}" wire:navigate class="w-full sm:w-auto">New Challan</flux:button>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" placeholder="Search challan #, order, buyer…" icon="magnifying-glass" class="max-w-sm" />

    <flux:table :paginate="$challans">
        <flux:table.columns>
            <flux:table.column>Challan #</flux:table.column>
            <flux:table.column>Date</flux:table.column>
            <flux:table.column>Order</flux:table.column>
            <flux:table.column>Buyer</flux:table.column>
            <flux:table.column class="text-right">Qty (pcs)</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($challans as $challan)
                <flux:table.row wire:key="challan-{{ $challan->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $challan->challan_no }}</flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">{{ $challan->date->format('d-M-Y') }}</flux:table.cell>
                    <flux:table.cell>{{ $challan->salesOrder->order_no }}</flux:table.cell>
                    <flux:table.cell>{{ $challan->effectiveBuyer()?->name ?? '—' }}</flux:table.cell>
                    <flux:table.cell class="text-right tabular-nums">{{ number_format($challan->totalQty()) }}</flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="printer" href="{{ route('delivery-challans.print', $challan) }}" wire:navigate aria-label="Print" />
                            <flux:button size="sm" variant="ghost" icon="pencil" href="{{ route('delivery-challans.edit', $challan) }}" wire:navigate aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $challan->id }})" wire:confirm="Delete this challan? Its quantity returns to FG stock." aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center text-zinc-500">No challans found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
