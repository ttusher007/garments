<?php

use App\Exceptions\DuplicateSubmissionException;
use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\PreventsDoubleSubmission;
use App\Models\Buyer;
use App\Models\CommercialInvoice;
use App\Models\DeliveryChallan;
use App\Models\Lc;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Commercial Invoice')] class extends Component {
    use AuthorizesAccess, PreventsDoubleSubmission;

    public ?int $invoiceId = null;

    public string $invoice_no = '';
    public ?int $buyer_id = null;
    public ?int $lc_id = null;
    public string $date = '';
    public ?string $incoterm = null;
    public ?string $port_of_loading = null;
    public ?string $port_of_discharge = null;
    public string $status = 'draft';
    public ?string $realized_date = null;
    public ?string $realized_amount_usd = null;
    public ?string $remarks = null;

    /** @var array<int, int> ids of the challans included on this invoice */
    public array $challanIds = [];

    public function mount(?CommercialInvoice $commercialInvoice = null): void
    {
        $this->authorizePage('export-docs.manage');
        $this->newSubmissionToken();
        $this->date = now()->toDateString();

        if ($commercialInvoice && $commercialInvoice->exists) {
            $this->invoiceId = $commercialInvoice->id;
            $this->invoice_no = $commercialInvoice->invoice_no;
            $this->buyer_id = $commercialInvoice->buyer_id;
            $this->lc_id = $commercialInvoice->lc_id;
            $this->date = $commercialInvoice->date->toDateString();
            $this->incoterm = $commercialInvoice->incoterm;
            $this->port_of_loading = $commercialInvoice->port_of_loading;
            $this->port_of_discharge = $commercialInvoice->port_of_discharge;
            $this->status = $commercialInvoice->status;
            $this->realized_date = $commercialInvoice->realized_date?->toDateString();
            $this->realized_amount_usd = $commercialInvoice->realized_amount_usd !== null ? (string) (float) $commercialInvoice->realized_amount_usd : null;
            $this->remarks = $commercialInvoice->remarks;
            $this->challanIds = $commercialInvoice->challans()->pluck('id')->all();
        }
    }

    public function updatedBuyerId(): void
    {
        $this->lc_id = null;
        $this->challanIds = [];
    }

    /** Challans of this buyer that are un-invoiced (or already on this invoice). */
    public function getAvailableChallansProperty()
    {
        if (! $this->buyer_id) {
            return collect();
        }

        return DeliveryChallan::with(['salesOrder.buyer', 'items.orderItem'])
            ->where(function ($q) {
                $q->whereNull('commercial_invoice_id');
                if ($this->invoiceId) {
                    $q->orWhere('commercial_invoice_id', $this->invoiceId);
                }
            })
            ->where(function ($q) {
                $q->where('buyer_id', $this->buyer_id)
                    ->orWhere(fn ($w) => $w->whereNull('buyer_id')
                        ->whereHas('salesOrder', fn ($s) => $s->where('buyer_id', $this->buyer_id)));
            })
            ->orderBy('date')
            ->get();
    }

    public function getTotalUsdProperty(): float
    {
        return round($this->availableChallans
            ->whereIn('id', $this->challanIds)
            ->sum(fn ($challan) => $challan->items->sum(fn ($line) => $line->qty * (float) $line->orderItem->unit_price)), 2);
    }

    public function save()
    {
        $this->validate([
            'invoice_no' => ['required', 'string', 'max:255', Rule::unique('commercial_invoices', 'invoice_no')->ignore($this->invoiceId)],
            'buyer_id' => ['required', 'integer', Rule::exists('buyers', 'id')],
            'lc_id' => ['nullable', 'integer', Rule::exists('lcs', 'id')->where('buyer_id', $this->buyer_id)],
            'date' => ['required', 'date'],
            'incoterm' => ['nullable', 'string', 'max:50'],
            'port_of_loading' => ['nullable', 'string', 'max:255'],
            'port_of_discharge' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(array_keys(CommercialInvoice::STATUSES))],
            'realized_date' => ['nullable', 'date'],
            'realized_amount_usd' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $valid = $this->availableChallans->pluck('id')->all();
        $selected = array_values(array_intersect(array_map('intval', $this->challanIds), $valid));

        if ($selected === []) {
            $this->addError('challanIds', 'Select at least one challan for this invoice.');

            return;
        }

        $header = [
            'invoice_no' => trim($this->invoice_no),
            'buyer_id' => $this->buyer_id,
            'lc_id' => $this->lc_id ?: null,
            'date' => $this->date,
            'incoterm' => $this->incoterm,
            'port_of_loading' => $this->port_of_loading,
            'port_of_discharge' => $this->port_of_discharge,
            'status' => $this->status,
            'realized_date' => $this->status === 'realized' ? ($this->realized_date ?: null) : null,
            'realized_amount_usd' => $this->status === 'realized' ? ($this->realized_amount_usd ?: null) : null,
            'remarks' => $this->remarks,
            'updated_by' => auth()->id(),
        ];

        try {
            $this->withSubmissionGuard('commercial-invoice', function () use ($header, $selected) {
                if ($this->invoiceId) {
                    $invoice = CommercialInvoice::findOrFail($this->invoiceId);
                    $invoice->update($header);
                    $invoice->challans()->update(['commercial_invoice_id' => null]);
                } else {
                    $invoice = CommercialInvoice::create($header + ['created_by' => auth()->id()]);
                }

                DeliveryChallan::whereIn('id', $selected)->update(['commercial_invoice_id' => $invoice->id]);
            });
        } catch (DuplicateSubmissionException) {
            $this->addError('challanIds', 'This invoice was already submitted.');

            return;
        }

        session()->flash('flash', ['type' => 'success', 'message' => $this->invoiceId ? 'Invoice updated.' : 'Invoice created.']);

        return $this->redirect(route('export-docs.invoices'), navigate: true);
    }

    public function with(): array
    {
        return [
            'buyers' => Buyer::active()->orderBy('name')->get(['id', 'name']),
            'lcs' => $this->buyer_id
                ? Lc::where('buyer_id', $this->buyer_id)->orderBy('lc_no')->get(['id', 'lc_no'])
                : collect(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">{{ $invoiceId ? 'Edit Commercial Invoice' : 'New Commercial Invoice' }}</flux:heading>

    <form wire:submit="save" class="flex flex-col gap-6">
        <flux:card class="flex flex-col gap-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <flux:field>
                    <flux:label>Invoice #</flux:label>
                    <flux:input wire:model="invoice_no" placeholder="e.g. CI-2026-001" />
                    <flux:error name="invoice_no" />
                </flux:field>
                <flux:field>
                    <flux:label>Buyer</flux:label>
                    <flux:select wire:model.live="buyer_id">
                        <flux:select.option value="">Select buyer…</flux:select.option>
                        @foreach ($buyers as $b)
                            <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="buyer_id" />
                </flux:field>
                <flux:field>
                    <flux:label>LC/TT (optional)</flux:label>
                    <flux:select wire:model="lc_id">
                        <flux:select.option value="">— No LC/TT —</flux:select.option>
                        @foreach ($lcs as $lc)
                            <flux:select.option value="{{ $lc->id }}">{{ $lc->lc_no }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="lc_id" />
                </flux:field>
                <flux:field>
                    <flux:label>Date</flux:label>
                    <flux:input type="date" wire:model="date" />
                    <flux:error name="date" />
                </flux:field>
                <flux:field>
                    <flux:label>Incoterm</flux:label>
                    <flux:input wire:model="incoterm" placeholder="FOB / CFR / CIF…" />
                    <flux:error name="incoterm" />
                </flux:field>
                <flux:field>
                    <flux:label>Port of Loading</flux:label>
                    <flux:input wire:model="port_of_loading" placeholder="Chattogram" />
                    <flux:error name="port_of_loading" />
                </flux:field>
                <flux:field>
                    <flux:label>Port of Discharge</flux:label>
                    <flux:input wire:model="port_of_discharge" />
                    <flux:error name="port_of_discharge" />
                </flux:field>
                <flux:field>
                    <flux:label>Status</flux:label>
                    <flux:select wire:model.live="status">
                        @foreach (\App\Models\CommercialInvoice::STATUSES as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="status" />
                </flux:field>
                @if ($status === 'realized')
                    <flux:field>
                        <flux:label>Realized Date</flux:label>
                        <flux:input type="date" wire:model="realized_date" />
                        <flux:error name="realized_date" />
                    </flux:field>
                    <flux:field>
                        <flux:label>Realized Amount (US$)</flux:label>
                        <flux:input type="number" step="0.01" wire:model="realized_amount_usd" />
                        <flux:error name="realized_amount_usd" />
                    </flux:field>
                @endif
                <flux:field class="sm:col-span-2">
                    <flux:label>Remarks</flux:label>
                    <flux:input wire:model="remarks" />
                    <flux:error name="remarks" />
                </flux:field>
            </div>
        </flux:card>

        @if ($buyer_id)
            <flux:card class="flex flex-col gap-4">
                <flux:heading size="sm">Challans on This Invoice</flux:heading>

                @if ($this->availableChallans->isEmpty())
                    <flux:text class="text-zinc-500">No un-invoiced challans for this buyer yet.</flux:text>
                @else
                    <div class="flex flex-col divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->availableChallans as $challan)
                            @php
                                $value = $challan->items->sum(fn ($line) => $line->qty * (float) $line->orderItem->unit_price);
                            @endphp
                            <label class="flex cursor-pointer items-center justify-between gap-3 py-2 text-sm" wire:key="ch-{{ $challan->id }}">
                                <span class="flex items-center gap-3">
                                    <flux:checkbox wire:model.live="challanIds" value="{{ $challan->id }}" />
                                    <span>
                                        <span class="font-medium text-zinc-800 dark:text-white">{{ $challan->challan_no }}</span>
                                        <span class="text-zinc-500">— {{ $challan->date->format('d-M-Y') }}, order {{ $challan->salesOrder->order_no }}, {{ number_format($challan->totalQty()) }} pcs</span>
                                    </span>
                                </span>
                                <span class="tabular-nums">US$ {{ number_format($value, 2) }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="flex justify-end border-t border-zinc-200 pt-3 text-sm font-semibold dark:border-zinc-700">
                        Invoice total: US$ {{ number_format($this->totalUsd, 2) }}
                    </div>
                @endif

                <flux:error name="challanIds" />
            </flux:card>
        @endif

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <flux:button href="{{ route('export-docs.invoices') }}" wire:navigate variant="ghost" class="w-full sm:w-auto">Cancel</flux:button>
            <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">Save Invoice</flux:button>
        </div>
    </form>
</div>
