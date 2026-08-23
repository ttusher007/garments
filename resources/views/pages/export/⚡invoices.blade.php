<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\CommercialInvoice;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Commercial Invoices')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public string $search = '';
    public string $status = '';

    public function mount(): void
    {
        $this->authorizePage('export-docs.manage');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function delete(int $id): void
    {
        $invoice = CommercialInvoice::findOrFail($id);
        $invoice->challans()->update(['commercial_invoice_id' => null]);
        $invoice->delete();
        $this->notify('Invoice deleted. Its challans are un-invoiced again.');
    }

    public function with(): array
    {
        return [
            'invoices' => CommercialInvoice::query()
                ->with(['buyer', 'lc', 'challans.items.orderItem'])
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('invoice_no', 'like', "%{$this->search}%")
                    ->orWhereHas('buyer', fn ($b) => $b->where('name', 'like', "%{$this->search}%"))
                    ->orWhereHas('lc', fn ($l) => $l->where('lc_no', 'like', "%{$this->search}%"))))
                ->when($this->status, fn ($q, $v) => $q->where('status', $v))
                ->latest('date')
                ->latest('id')
                ->paginate(10),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Commercial Invoices</flux:heading>
        <flux:button variant="primary" icon="plus" href="{{ route('export-docs.invoices.create') }}" wire:navigate class="w-full sm:w-auto">New Invoice</flux:button>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:input wire:model.live.debounce.300ms="search" placeholder="Search invoice #, buyer, LC/TT…" icon="magnifying-glass" class="max-w-sm" />
        <flux:select wire:model.live="status" class="max-w-48">
            <flux:select.option value="">All statuses</flux:select.option>
            @foreach (\App\Models\CommercialInvoice::STATUSES as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$invoices">
        <flux:table.columns>
            <flux:table.column>Invoice #</flux:table.column>
            <flux:table.column>Date</flux:table.column>
            <flux:table.column>Buyer</flux:table.column>
            <flux:table.column>LC/TT</flux:table.column>
            <flux:table.column class="text-right">Qty (pcs)</flux:table.column>
            <flux:table.column class="text-right">Value (US$)</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($invoices as $invoice)
                <flux:table.row wire:key="invoice-{{ $invoice->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $invoice->invoice_no }}</flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">{{ $invoice->date->format('d-M-Y') }}</flux:table.cell>
                    <flux:table.cell>{{ $invoice->buyer->name }}</flux:table.cell>
                    <flux:table.cell>{{ $invoice->lc?->lc_no ?: '—' }}</flux:table.cell>
                    <flux:table.cell class="text-right tabular-nums">{{ number_format($invoice->totalQty()) }}</flux:table.cell>
                    <flux:table.cell class="text-right tabular-nums">{{ number_format($invoice->totalUsd(), 2) }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="['draft' => 'zinc', 'submitted' => 'blue', 'realized' => 'lime', 'cancelled' => 'red'][$invoice->status] ?? 'zinc'" size="sm">{{ $invoice->statusLabel() }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="printer" href="{{ route('export-docs.invoices.print', $invoice) }}" wire:navigate aria-label="Print" />
                            <flux:button size="sm" variant="ghost" icon="pencil" href="{{ route('export-docs.invoices.edit', $invoice) }}" wire:navigate aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $invoice->id }})" wire:confirm="Delete this invoice? Its challans become un-invoiced." aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="8" class="text-center text-zinc-500">No invoices found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
