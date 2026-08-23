<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Buyer;
use App\Models\Lc;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('LC/TT')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public string $search = '';
    public bool $showModal = false;
    public ?int $editingId = null;

    public string $lc_no = '';
    public ?int $buyer_id = null;
    public string $lc_date = '';
    public ?string $expiry_date = null;
    public ?string $last_shipment_date = null;
    public string $amount_usd = '';
    public string $bank = '';
    public string $status = 'open';
    public string $remarks = '';

    public function mount(): void
    {
        $this->authorizePage('export-docs.manage');
    }

    protected function rules(): array
    {
        return [
            'lc_no' => ['required', 'string', 'max:255', Rule::unique('lcs', 'lc_no')->ignore($this->editingId)],
            'buyer_id' => ['required', 'integer', Rule::exists('buyers', 'id')],
            'lc_date' => ['required', 'date'],
            'expiry_date' => ['nullable', 'date', 'after_or_equal:lc_date'],
            'last_shipment_date' => ['nullable', 'date', 'after_or_equal:lc_date'],
            'amount_usd' => ['required', 'numeric', 'gt:0'],
            'bank' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(array_keys(Lc::STATUSES))],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->reset(['editingId', 'lc_no', 'buyer_id', 'expiry_date', 'last_shipment_date', 'amount_usd', 'bank', 'remarks']);
        $this->lc_date = now()->toDateString();
        $this->status = 'open';
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $lc = Lc::findOrFail($id);
        $this->editingId = $lc->id;
        $this->lc_no = $lc->lc_no;
        $this->buyer_id = $lc->buyer_id;
        $this->lc_date = $lc->lc_date->toDateString();
        $this->expiry_date = $lc->expiry_date?->toDateString();
        $this->last_shipment_date = $lc->last_shipment_date?->toDateString();
        $this->amount_usd = (string) (float) $lc->amount_usd;
        $this->bank = (string) $lc->bank;
        $this->status = $lc->status;
        $this->remarks = (string) $lc->remarks;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function save(): void
    {
        $data = $this->validate();
        $data['expiry_date'] = $data['expiry_date'] ?: null;
        $data['last_shipment_date'] = $data['last_shipment_date'] ?: null;

        Lc::updateOrCreate(['id' => $this->editingId], $data);

        $this->showModal = false;
        $this->notify($this->editingId ? 'LC/TT updated.' : 'LC/TT created.');
    }

    public function delete(int $id): void
    {
        $lc = Lc::withCount(['salesOrders', 'invoices'])->findOrFail($id);

        if ($lc->sales_orders_count > 0 || $lc->invoices_count > 0) {
            $this->notify('This LC/TT is linked to orders or invoices. Mark it Closed or Cancelled instead.', 'error');

            return;
        }

        $lc->delete();
        $this->notify('LC/TT deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function with(): array
    {
        return [
            'lcs' => Lc::query()
                ->with(['buyer', 'invoices.challans.items.orderItem'])
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('lc_no', 'like', "%{$this->search}%")
                    ->orWhereHas('buyer', fn ($b) => $b->where('name', 'like', "%{$this->search}%"))))
                ->latest('lc_date')
                ->latest('id')
                ->paginate(10),
            'buyers' => Buyer::active()->orderBy('name')->get(['id', 'name']),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">LC/TT</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto">Add LC/TT</flux:button>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" placeholder="Search LC/TT #, buyer…" icon="magnifying-glass" class="max-w-sm" />

    <flux:table :paginate="$lcs">
        <flux:table.columns>
            <flux:table.column>LC/TT #</flux:table.column>
            <flux:table.column>Buyer</flux:table.column>
            <flux:table.column>LC/TT Date</flux:table.column>
            <flux:table.column>Expiry</flux:table.column>
            <flux:table.column class="text-right">Amount (US$)</flux:table.column>
            <flux:table.column class="text-right">Invoiced (US$)</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($lcs as $lc)
                @php
                    $invoiced = $lc->invoices->where('status', '!=', 'cancelled')->sum(fn ($inv) => $inv->totalUsd());
                @endphp
                <flux:table.row wire:key="lc-{{ $lc->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $lc->lc_no }}</flux:table.cell>
                    <flux:table.cell>{{ $lc->buyer->name }}</flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">{{ $lc->lc_date->format('d-M-Y') }}</flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap {{ $lc->expiry_date?->isPast() && in_array($lc->status, ['open', 'amended']) ? 'text-red-600 font-medium' : '' }}">
                        {{ $lc->expiry_date?->format('d-M-Y') ?: '—' }}
                    </flux:table.cell>
                    <flux:table.cell class="text-right tabular-nums">{{ number_format($lc->amount_usd, 2) }}</flux:table.cell>
                    <flux:table.cell class="text-right tabular-nums {{ $invoiced > (float) $lc->amount_usd ? 'text-red-600 font-medium' : '' }}">{{ number_format($invoiced, 2) }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="['open' => 'lime', 'amended' => 'amber', 'closed' => 'zinc', 'cancelled' => 'red'][$lc->status] ?? 'zinc'" size="sm">{{ $lc->statusLabel() }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $lc->id }})" aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $lc->id }})" wire:confirm="Delete this LC/TT?" aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="8" class="text-center text-zinc-500">No LC/TT records found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-lg">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit LC/TT' : 'Add LC/TT' }}</flux:heading>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>LC/TT #</flux:label>
                    <flux:input wire:model="lc_no" />
                    <flux:error name="lc_no" />
                </flux:field>
                <flux:field>
                    <flux:label>Buyer</flux:label>
                    <flux:select wire:model="buyer_id">
                        <flux:select.option value="">Select buyer…</flux:select.option>
                        @foreach ($buyers as $b)
                            <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="buyer_id" />
                </flux:field>
                <flux:field>
                    <flux:label>LC/TT Date</flux:label>
                    <flux:input type="date" wire:model="lc_date" />
                    <flux:error name="lc_date" />
                </flux:field>
                <flux:field>
                    <flux:label>Amount (US$)</flux:label>
                    <flux:input type="number" step="0.01" wire:model="amount_usd" />
                    <flux:error name="amount_usd" />
                </flux:field>
                <flux:field>
                    <flux:label>Expiry Date</flux:label>
                    <flux:input type="date" wire:model="expiry_date" />
                    <flux:error name="expiry_date" />
                </flux:field>
                <flux:field>
                    <flux:label>Last Shipment Date</flux:label>
                    <flux:input type="date" wire:model="last_shipment_date" />
                    <flux:error name="last_shipment_date" />
                </flux:field>
                <flux:field>
                    <flux:label>Bank</flux:label>
                    <flux:input wire:model="bank" />
                    <flux:error name="bank" />
                </flux:field>
                <flux:field>
                    <flux:label>Status</flux:label>
                    <flux:select wire:model="status">
                        @foreach (\App\Models\Lc::STATUSES as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="status" />
                </flux:field>
            </div>

            <flux:field>
                <flux:label>Remarks</flux:label>
                <flux:input wire:model="remarks" />
                <flux:error name="remarks" />
            </flux:field>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeModal" type="button">Cancel</flux:button>
                <flux:button variant="primary" type="submit">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
