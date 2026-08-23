<?php

use App\Exceptions\DuplicateSubmissionException;
use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\PreventsDoubleSubmission;
use App\Models\DeliveryChallan;
use App\Models\SalesOrder;
use App\Services\InventoryReportService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Delivery Challan')] class extends Component {
    use AuthorizesAccess, PreventsDoubleSubmission;

    public ?int $challanId = null;

    public string $challan_no = '';
    public ?int $sales_order_id = null;
    public ?int $buyer_id = null;   // required for own-brand stock orders
    public string $date = '';
    public ?string $vehicle_no = null;
    public ?string $destination = null;
    public ?string $remarks = null;

    /** @var array<int, array{sales_order_item_id:int, label:string, shippable:int, qty:string, cartons:string}> */
    public array $lines = [];

    public function mount(?DeliveryChallan $deliveryChallan = null): void
    {
        $this->authorizePage('delivery-challans.manage');
        $this->newSubmissionToken();
        $this->date = now()->toDateString();

        if ($deliveryChallan && $deliveryChallan->exists) {
            $this->challanId = $deliveryChallan->id;
            $this->challan_no = $deliveryChallan->challan_no;
            $this->sales_order_id = $deliveryChallan->sales_order_id;
            $this->buyer_id = $deliveryChallan->buyer_id;
            $this->date = $deliveryChallan->date->toDateString();
            $this->vehicle_no = $deliveryChallan->vehicle_no;
            $this->destination = $deliveryChallan->destination;
            $this->remarks = $deliveryChallan->remarks;
        }

        $this->loadLines();
    }

    /** One line per order item, pre-filled with saved challan qty when editing. */
    public function loadLines(): void
    {
        if (! $this->sales_order_id) {
            $this->lines = [];

            return;
        }

        $order = SalesOrder::with('items.style', 'items.color')->find($this->sales_order_id);
        if (! $order) {
            $this->lines = [];

            return;
        }

        $service = app(InventoryReportService::class);
        $saved = $this->challanId
            ? DeliveryChallan::find($this->challanId)?->items->keyBy('sales_order_item_id') ?? collect()
            : collect();

        $this->lines = $order->items->map(fn ($item) => [
            'sales_order_item_id' => $item->id,
            'label' => "{$item->style->style_no} — {$item->description}".($item->color ? " ({$item->color->name})" : ''),
            'shippable' => $service->shippableQty($item->id, $this->challanId),
            'qty' => isset($saved[$item->id]) ? (string) $saved[$item->id]->qty : '',
            'cartons' => isset($saved[$item->id]) && $saved[$item->id]->cartons ? (string) $saved[$item->id]->cartons : '',
        ])->all();
    }

    public function updatedSalesOrderId(): void
    {
        $this->resetValidation();
        $this->buyer_id = null;
        $this->loadLines();
    }

    public function getSelectedOrderProperty(): ?SalesOrder
    {
        return $this->sales_order_id ? SalesOrder::find($this->sales_order_id) : null;
    }

    public function save()
    {
        $this->validate([
            'challan_no' => ['required', 'string', 'max:50', Rule::unique('delivery_challans', 'challan_no')->ignore($this->challanId)],
            'sales_order_id' => ['required', 'integer', Rule::exists('sales_orders', 'id')],
            'buyer_id' => [Rule::requiredIf((bool) $this->selectedOrder?->isStockOrder()), 'nullable', 'integer', Rule::exists('buyers', 'id')],
            'date' => ['required', 'date'],
            'vehicle_no' => ['nullable', 'string', 'max:255'],
            'destination' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $shipLines = collect($this->lines)->filter(fn ($l) => (int) ($l['qty'] ?: 0) > 0)->values();

        if ($shipLines->isEmpty()) {
            $this->addError('lines', 'Enter a shipped quantity for at least one item.');

            return;
        }

        foreach ($shipLines as $line) {
            if ((int) $line['qty'] > $line['shippable']) {
                $this->addError('lines', "\"{$line['label']}\": only ".number_format($line['shippable']).' pcs are in finished-goods stock.');

                return;
            }
        }

        $header = [
            'challan_no' => trim($this->challan_no),
            'sales_order_id' => $this->sales_order_id,
            'buyer_id' => $this->selectedOrder?->isStockOrder() ? $this->buyer_id : null,
            'date' => $this->date,
            'vehicle_no' => $this->vehicle_no,
            'destination' => $this->destination,
            'remarks' => $this->remarks,
            'updated_by' => auth()->id(),
        ];

        try {
            $this->withSubmissionGuard('delivery-challan', function () use ($header, $shipLines) {
                if ($this->challanId) {
                    $challan = DeliveryChallan::findOrFail($this->challanId);
                    $challan->update($header);
                    $challan->items()->delete();
                } else {
                    $challan = DeliveryChallan::create($header + ['created_by' => auth()->id()]);
                }

                foreach ($shipLines as $line) {
                    $challan->items()->create([
                        'sales_order_item_id' => $line['sales_order_item_id'],
                        'qty' => (int) $line['qty'],
                        'cartons' => (int) ($line['cartons'] ?: 0) ?: null,
                    ]);
                }

                app(\App\Services\AccountingIntegrationService::class)->postChallan($challan->refresh());
            });
        } catch (DuplicateSubmissionException) {
            $this->addError('lines', 'This challan was already submitted.');

            return;
        }

        session()->flash('flash', ['type' => 'success', 'message' => $this->challanId ? 'Challan updated.' : 'Challan created.']);

        return $this->redirect(route('delivery-challans.manage'), navigate: true);
    }

    public function with(): array
    {
        return [
            'orders' => SalesOrder::with('buyer')
                ->whereNotIn('status', ['cancelled'])
                ->latest('order_date')->latest('id')
                ->get(['id', 'order_no', 'order_type', 'buyer_id']),
            'buyers' => \App\Models\Buyer::active()->orderBy('name')->get(['id', 'name']),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">{{ $challanId ? 'Edit Delivery Challan' : 'New Delivery Challan' }}</flux:heading>

    <form wire:submit="save" class="flex flex-col gap-6">
        <flux:card class="flex flex-col gap-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <flux:field>
                    <flux:label>Challan #</flux:label>
                    <flux:input wire:model="challan_no" placeholder="e.g. DC-2026-001" />
                    <flux:error name="challan_no" />
                </flux:field>
                <flux:field>
                    <flux:label>Sales Order</flux:label>
                    <flux:select wire:model.live="sales_order_id">
                        <flux:select.option value="">Select order…</flux:select.option>
                        @foreach ($orders as $o)
                            <flux:select.option value="{{ $o->id }}">{{ $o->order_no }} — {{ $o->buyerLabel() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="sales_order_id" />
                </flux:field>
                @if ($this->selectedOrder?->isStockOrder())
                    <flux:field>
                        <flux:label>Sold To (Buyer)</flux:label>
                        <flux:select wire:model="buyer_id">
                            <flux:select.option value="">Select buyer…</flux:select.option>
                            @foreach ($buyers as $b)
                                <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="buyer_id" />
                    </flux:field>
                @endif
                <flux:field>
                    <flux:label>Date</flux:label>
                    <flux:input type="date" wire:model="date" />
                    <flux:error name="date" />
                </flux:field>
                <flux:field>
                    <flux:label>Vehicle #</flux:label>
                    <flux:input wire:model="vehicle_no" />
                    <flux:error name="vehicle_no" />
                </flux:field>
                <flux:field>
                    <flux:label>Destination</flux:label>
                    <flux:input wire:model="destination" placeholder="Port / buyer warehouse…" />
                    <flux:error name="destination" />
                </flux:field>
                <flux:field>
                    <flux:label>Remarks</flux:label>
                    <flux:input wire:model="remarks" />
                    <flux:error name="remarks" />
                </flux:field>
            </div>
        </flux:card>

        @if ($lines !== [])
            <flux:card class="flex flex-col gap-4">
                <flux:heading size="sm">Shipment Items</flux:heading>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[560px] text-sm">
                        <thead>
                            <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                                <th class="py-2 pr-2">Style / Item</th>
                                <th class="py-2 pr-2 text-right">FG Available</th>
                                <th class="py-2 pr-2 text-right">Ship Qty (pcs)</th>
                                <th class="py-2 pr-2 text-right">Cartons</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lines as $i => $line)
                                <tr wire:key="challan-line-{{ $line['sales_order_item_id'] }}" class="border-b border-zinc-100 dark:border-zinc-800">
                                    <td class="py-2 pr-2 font-medium text-zinc-800 dark:text-white">{{ $line['label'] }}</td>
                                    <td class="py-2 pr-2 text-right tabular-nums {{ $line['shippable'] <= 0 ? 'text-zinc-400' : '' }}">{{ number_format($line['shippable']) }}</td>
                                    <td class="py-2 pr-2 min-w-28">
                                        <flux:input type="number" min="0" size="sm" wire:model="lines.{{ $i }}.qty" class="text-right" />
                                    </td>
                                    <td class="py-2 pr-2 min-w-24">
                                        <flux:input type="number" min="0" size="sm" wire:model="lines.{{ $i }}.cartons" class="text-right" />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <flux:error name="lines" />
            </flux:card>
        @endif

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <flux:button href="{{ route('delivery-challans.manage') }}" wire:navigate variant="ghost" class="w-full sm:w-auto">Cancel</flux:button>
            <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">Save Challan</flux:button>
        </div>
    </form>
</div>
