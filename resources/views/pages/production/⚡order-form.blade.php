<?php

use App\Exceptions\DuplicateSubmissionException;
use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\PreventsDoubleSubmission;
use App\Models\Color;
use App\Models\ProductionEntry;
use App\Models\ProductionUnit;
use App\Models\SalesOrder;
use App\Models\Style;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Sales Order')] class extends Component {
    use AuthorizesAccess, PreventsDoubleSubmission;

    public ?int $orderId = null;

    public string $order_no = '';
    public string $order_type = 'buyer';
    public ?int $buyer_id = null;
    public ?int $lc_id = null;
    public string $modality = 'own';
    public ?int $production_unit_id = null;
    public ?string $subcontract_rate = null;
    public string $order_date = '';
    public ?string $ship_date = null;
    public string $status = 'open';
    public ?string $usd_rate = null;
    public ?string $remarks = null;

    /** @var array<int, array{id:?int, style_id:?int, color_id:?int, description:string, order_qty:string, unit_price:string}> */
    public array $items = [];

    public function mount(?SalesOrder $salesOrder = null): void
    {
        $this->authorizePage('sales-orders.manage');
        $this->newSubmissionToken();
        $this->order_date = now()->toDateString();

        if ($salesOrder && $salesOrder->exists) {
            $this->orderId = $salesOrder->id;
            $this->order_no = $salesOrder->order_no;
            $this->order_type = $salesOrder->order_type;
            $this->buyer_id = $salesOrder->buyer_id;
            $this->lc_id = $salesOrder->lc_id;
            $this->modality = $salesOrder->modality;
            $this->production_unit_id = $salesOrder->production_unit_id;
            $this->subcontract_rate = $salesOrder->subcontract_rate !== null ? (string) (float) $salesOrder->subcontract_rate : null;
            $this->order_date = $salesOrder->order_date->toDateString();
            $this->ship_date = $salesOrder->ship_date?->toDateString();
            $this->status = $salesOrder->status;
            $this->usd_rate = $salesOrder->usd_rate !== null ? (string) (float) $salesOrder->usd_rate : null;
            $this->remarks = $salesOrder->remarks;
            $this->items = $salesOrder->items->map(fn ($i) => [
                'id' => $i->id,
                'style_id' => $i->style_id,
                'color_id' => $i->color_id,
                'description' => $i->description,
                'order_qty' => (string) $i->order_qty,
                'unit_price' => (string) (float) $i->unit_price,
            ])->all();
        } else {
            $this->items = [$this->emptyItem()];
        }
    }

    private function emptyItem(): array
    {
        return ['id' => null, 'style_id' => null, 'color_id' => null, 'description' => '', 'order_qty' => '', 'unit_price' => ''];
    }

    public function addItem(): void
    {
        $this->items[] = $this->emptyItem();
    }

    public function removeItem(int $index): void
    {
        if (count($this->items) <= 1) {
            return;
        }

        $itemId = $this->items[$index]['id'] ?? null;
        if ($itemId && ProductionEntry::where('sales_order_item_id', $itemId)->exists()) {
            $this->addError('items', 'This item already has production entries and cannot be removed.');

            return;
        }

        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function updatedOrderType(): void
    {
        if ($this->order_type === 'stock') {
            $this->buyer_id = null;
            $this->lc_id = null;
        }
        $this->clearItemStyles();
    }

    public function updatedBuyerId(): void
    {
        $this->lc_id = null;
        // Style options are buyer-scoped — drop picks that won't appear in the new list.
        $this->clearItemStyles();
    }

    private function clearItemStyles(): void
    {
        foreach ($this->items as $i => $item) {
            $this->items[$i]['style_id'] = null;
        }
    }

    public function updatedModality(): void
    {
        // Own orders point at own units, subcontract orders at subcontract factories.
        $this->production_unit_id = null;
        if ($this->modality === 'own') {
            $this->subcontract_rate = null;
        }
    }

    public function updated($property): void
    {
        // Auto-fill the item description from the chosen style; clear color so a
        // previous style's color can't linger as a duplicate against the new style.
        if (preg_match('/^items\.(\d+)\.style_id$/', (string) $property, $m)) {
            $i = (int) $m[1];
            $this->items[$i]['color_id'] = null;
            $style = $this->items[$i]['style_id'] ? Style::find($this->items[$i]['style_id']) : null;
            if ($style && trim($this->items[$i]['description']) === '') {
                $this->items[$i]['description'] = $style->name;
            }
        }
    }

    /**
     * Colors still available for a line: hide any color (including "no color") already
     * taken by another line with the same style on this order.
     */
    public function colorsForRow(int $index, array $row, $colors)
    {
        $styleId = $row['style_id'] ?? null;
        if (! $styleId) {
            return $colors;
        }

        $usedColorIds = collect($this->items)
            ->except($index)
            ->filter(fn ($other) => (int) ($other['style_id'] ?? 0) === (int) $styleId)
            ->map(fn ($other) => ($other['color_id'] ?? null) ? (int) $other['color_id'] : 0)
            ->all();

        return $colors->reject(fn ($c) => in_array((int) $c->id, $usedColorIds, true));
    }

    /** Whether another line already claims this style with no color. */
    public function noColorTakenForRow(int $index, array $row): bool
    {
        $styleId = $row['style_id'] ?? null;
        if (! $styleId) {
            return false;
        }

        return collect($this->items)
            ->except($index)
            ->contains(fn ($other) => (int) ($other['style_id'] ?? 0) === (int) $styleId
                && empty($other['color_id'] ?? null));
    }

    public function getTotalsProperty(): array
    {
        $qty = 0;
        $value = 0.0;
        foreach ($this->items as $item) {
            $qty += (int) ($item['order_qty'] ?: 0);
            $value += (int) ($item['order_qty'] ?: 0) * (float) ($item['unit_price'] ?: 0);
        }

        return ['qty' => $qty, 'value' => $value];
    }

    public function save()
    {
        $this->validate([
            'order_no' => ['required', 'string', 'max:50', Rule::unique('sales_orders', 'order_no')->ignore($this->orderId)],
            'order_type' => ['required', Rule::in(array_keys(SalesOrder::ORDER_TYPES))],
            'buyer_id' => [Rule::requiredIf($this->order_type === 'buyer'), 'nullable', 'integer', Rule::exists('buyers', 'id')],
            'lc_id' => ['nullable', 'integer', Rule::exists('lcs', 'id')->where('buyer_id', $this->buyer_id)],
            'modality' => ['required', Rule::in(array_keys(SalesOrder::MODALITIES))],
            'production_unit_id' => ['nullable', 'integer', Rule::exists('production_units', 'id')],
            'subcontract_rate' => ['nullable', 'numeric', 'min:0'],
            'order_date' => ['required', 'date'],
            'ship_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'status' => ['required', Rule::in(array_keys(SalesOrder::STATUSES))],
            'usd_rate' => ['nullable', 'numeric', 'gt:0'],
            'remarks' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.style_id' => [
                'required',
                'integer',
                Rule::exists('styles', 'id')->where(function ($q) {
                    if ($this->order_type === 'stock') {
                        $q->whereNull('buyer_id');
                    } else {
                        $q->where('buyer_id', $this->buyer_id);
                    }
                }),
            ],
            'items.*.color_id' => ['nullable', 'integer', Rule::exists('colors', 'id')],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.order_qty' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ], [], [
            'items.*.style_id' => 'style',
            'items.*.color_id' => 'color',
            'items.*.description' => 'description',
            'items.*.order_qty' => 'quantity',
            'items.*.unit_price' => 'unit price',
        ]);

        $styleColorKeys = array_map(fn ($i) => $i['style_id'].':'.($i['color_id'] ?? 0), $this->items);
        if (count($styleColorKeys) !== count(array_unique($styleColorKeys))) {
            $this->addError('items', 'The same style and color appears on more than one line. Combine them into one line.');

            return;
        }

        $header = [
            'order_no' => trim($this->order_no),
            'order_type' => $this->order_type,
            'buyer_id' => $this->order_type === 'stock' ? null : $this->buyer_id,
            'lc_id' => $this->order_type === 'stock' ? null : ($this->lc_id ?: null),
            'modality' => $this->modality,
            'production_unit_id' => $this->production_unit_id ?: null,
            'subcontract_rate' => $this->modality === 'own' ? null : ($this->subcontract_rate ?: null),
            'order_date' => $this->order_date,
            'ship_date' => $this->ship_date ?: null,
            'status' => $this->status,
            'usd_rate' => $this->usd_rate ?: null,
            'remarks' => $this->remarks,
            'updated_by' => auth()->id(),
        ];

        try {
            $this->withSubmissionGuard('sales-order', function () use ($header) {
                if ($this->orderId) {
                    $order = SalesOrder::findOrFail($this->orderId);
                    $order->update($header);
                } else {
                    $order = SalesOrder::create($header + ['created_by' => auth()->id()]);
                }

                $existingIds = $order->items()->pluck('id')->all();

                $keptIds = [];
                foreach ($this->items as $item) {
                    // Only trust item ids that actually belong to this order.
                    $itemId = in_array((int) ($item['id'] ?? 0), $existingIds, true) ? (int) $item['id'] : null;
                    $saved = $order->items()->updateOrCreate(
                        ['id' => $itemId],
                        [
                            'style_id' => $item['style_id'],
                            'color_id' => $item['color_id'] ?? null,
                            'description' => trim($item['description']),
                            'order_qty' => (int) $item['order_qty'],
                            'unit_price' => $item['unit_price'],
                        ],
                    );
                    $keptIds[] = $saved->id;
                }

                // Items dropped from the form — refuse if they already have production entries.
                $removed = $order->items()->whereNotIn('id', $keptIds)->get();
                foreach ($removed as $item) {
                    if ($item->entries()->exists()) {
                        throw new RuntimeException("Item \"{$item->description}\" already has production entries and cannot be removed.");
                    }
                    $item->delete();
                }
            });
        } catch (DuplicateSubmissionException) {
            $this->addError('items', 'This order was already submitted.');

            return;
        } catch (RuntimeException $e) {
            $this->addError('items', $e->getMessage());

            return;
        }

        session()->flash('flash', ['type' => 'success', 'message' => $this->orderId ? 'Order updated.' : 'Order created.']);

        return $this->redirect(route('sales-orders.manage'), navigate: true);
    }

    /** Active styles for the current order: this buyer's catalogue, or own-brand (no buyer) for stock. */
    public function stylesForOrder()
    {
        $query = Style::active()->orderBy('style_no');

        if ($this->order_type === 'stock') {
            return $query->whereNull('buyer_id')->get(['id', 'style_no', 'name']);
        }

        if (! $this->buyer_id) {
            return collect();
        }

        return $query->where('buyer_id', $this->buyer_id)->get(['id', 'style_no', 'name']);
    }

    public function with(): array
    {
        return [
            'buyers' => \App\Models\Buyer::active()->orderBy('name')->get(['id', 'name']),
            'units' => ProductionUnit::active()
                ->where('type', $this->modality === 'own' ? 'own' : 'subcontract')
                ->orderBy('name')
                ->get(['id', 'name']),
            'styles' => $this->stylesForOrder(),
            'colors' => Color::active()->orderBy('name')->get(['id', 'name']),
            'lcs' => $this->buyer_id
                ? \App\Models\Lc::open()->where('buyer_id', $this->buyer_id)->orderBy('lc_no')->get(['id', 'lc_no'])
                : collect(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">{{ $orderId ? 'Edit Sales Order' : 'New Sales Order' }}</flux:heading>

    <form wire:submit="save" class="flex flex-col gap-6">
        <flux:card class="flex flex-col gap-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <flux:field>
                    <flux:label>Order #</flux:label>
                    <flux:input wire:model="order_no" placeholder="e.g. SO-2026-001" />
                    <flux:error name="order_no" />
                </flux:field>
                <flux:field>
                    <flux:label>Order For</flux:label>
                    <flux:select wire:model.live="order_type">
                        @foreach (\App\Models\SalesOrder::ORDER_TYPES as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="order_type" />
                </flux:field>
                @if ($order_type === 'buyer')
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
                @endif
                <flux:field>
                    <flux:label>Order Type</flux:label>
                    <flux:select wire:model.live="modality">
                        @foreach (\App\Models\SalesOrder::MODALITIES as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="modality" />
                </flux:field>
                <flux:field>
                    <flux:label>{{ $modality === 'own' ? 'Default Unit' : 'Subcontract Factory' }}</flux:label>
                    <flux:select wire:model="production_unit_id">
                        <flux:select.option value="">— Not set —</flux:select.option>
                        @foreach ($units as $u)
                            <flux:select.option value="{{ $u->id }}">{{ $u->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="production_unit_id" />
                </flux:field>
                @if ($modality !== 'own')
                    <flux:field>
                        <flux:label>Subcontract Rate (BDT/pc)</flux:label>
                        <flux:input type="number" step="0.01" wire:model="subcontract_rate" />
                        <flux:error name="subcontract_rate" />
                    </flux:field>
                @endif
                <flux:field>
                    <flux:label>Order Date</flux:label>
                    <flux:input type="date" wire:model="order_date" />
                    <flux:error name="order_date" />
                </flux:field>
                <flux:field>
                    <flux:label>Ship Date</flux:label>
                    <flux:input type="date" wire:model="ship_date" />
                    <flux:error name="ship_date" />
                </flux:field>
                <flux:field>
                    <flux:label>Status</flux:label>
                    <flux:select wire:model="status">
                        @foreach (\App\Models\SalesOrder::STATUSES as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="status" />
                </flux:field>
                <flux:field>
                    <flux:label>US$ Rate (৳ per US$)</flux:label>
                    <flux:input type="number" step="0.01" wire:model="usd_rate" placeholder="e.g. 118.50" />
                    <flux:error name="usd_rate" />
                </flux:field>
                <flux:field class="sm:col-span-2">
                    <flux:label>Remarks</flux:label>
                    <flux:input wire:model="remarks" />
                    <flux:error name="remarks" />
                </flux:field>
            </div>
        </flux:card>

        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">Order Items</flux:heading>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Style</th>
                            <th class="py-2 pr-2">Color</th>
                            <th class="py-2 pr-2">Description</th>
                            <th class="py-2 pr-2 text-right">Qty (pcs)</th>
                            <th class="py-2 pr-2 text-right">Unit Price (US$)</th>
                            <th class="py-2 pr-2 text-right">Value (US$)</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $i => $item)
                            <tr wire:key="item-{{ $i }}" class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pr-2 min-w-44">
                                    <flux:select wire:key="style-{{ $buyer_id }}-{{ $i }}" wire:model.live="items.{{ $i }}.style_id" size="sm">
                                        <flux:select.option value="">{{ $order_type === 'buyer' && ! $buyer_id ? 'Select buyer first…' : 'Select style…' }}</flux:select.option>
                                        @foreach ($styles as $s)
                                            <flux:select.option value="{{ $s->id }}">{{ $s->style_no }} — {{ $s->name }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </td>
                                <td class="py-2 pr-2 min-w-32">
                                    <flux:select wire:key="color-{{ $item['style_id'] }}-{{ $i }}" wire:model.live="items.{{ $i }}.color_id" size="sm">
                                        @unless ($this->noColorTakenForRow($i, $item))
                                            <flux:select.option value="">— No color —</flux:select.option>
                                        @endunless
                                        @foreach ($this->colorsForRow($i, $item, $colors) as $c)
                                            <flux:select.option value="{{ $c->id }}">{{ $c->name }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </td>
                                <td class="py-2 pr-2 min-w-40">
                                    <flux:input size="sm" wire:model="items.{{ $i }}.description" />
                                </td>
                                <td class="py-2 pr-2 min-w-24">
                                    <flux:input type="number" min="1" size="sm" wire:model.live="items.{{ $i }}.order_qty" class="text-right" />
                                </td>
                                <td class="py-2 pr-2 min-w-28">
                                    <flux:input type="number" step="0.0001" size="sm" wire:model.live="items.{{ $i }}.unit_price" class="text-right" />
                                </td>
                                <td class="py-2 pr-2 text-right tabular-nums">
                                    {{ number_format((int) ($item['order_qty'] ?: 0) * (float) ($item['unit_price'] ?: 0), 2) }}
                                </td>
                                <td class="py-2">
                                    <flux:button size="sm" variant="ghost" icon="x-mark" type="button" wire:click="removeItem({{ $i }})" aria-label="Remove item" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-medium">
                            <td colspan="3" class="py-2 pr-2">Total</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($this->totals['qty']) }}</td>
                            <td></td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($this->totals['value'], 2) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <flux:error name="items" />

            <flux:button type="button" variant="ghost" icon="plus" wire:click="addItem" class="self-start">Add Item</flux:button>
        </flux:card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <flux:button href="{{ route('sales-orders.manage') }}" wire:navigate variant="ghost" class="w-full sm:w-auto">Cancel</flux:button>
            <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">Save Order</flux:button>
        </div>
    </form>
</div>
