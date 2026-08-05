<?php

use App\Exceptions\DuplicateSubmissionException;
use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\PreventsDoubleSubmission;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Supplier;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Purchase Order')] class extends Component {
    use AuthorizesAccess, PreventsDoubleSubmission;

    public ?int $poId = null;

    public string $po_no = '';
    public ?int $supplier_id = null;
    public ?int $sales_order_id = null;
    public string $order_date = '';
    public ?string $expected_date = null;
    public string $status = 'draft';
    public ?string $payment_terms = null;
    public ?string $remarks = null;

    /** @var array<int, array{id:?int, item_id:?int, description:?string, qty:string, rate:string}> */
    public array $lines = [];

    public function mount(?PurchaseOrder $purchaseOrder = null): void
    {
        $this->authorizePage('purchase-orders.manage');
        $this->newSubmissionToken();
        $this->order_date = now()->toDateString();

        if ($purchaseOrder && $purchaseOrder->exists) {
            $this->poId = $purchaseOrder->id;
            $this->po_no = $purchaseOrder->po_no;
            $this->supplier_id = $purchaseOrder->supplier_id;
            $this->sales_order_id = $purchaseOrder->sales_order_id;
            $this->order_date = $purchaseOrder->order_date->toDateString();
            $this->expected_date = $purchaseOrder->expected_date?->toDateString();
            $this->status = $purchaseOrder->status;
            $this->payment_terms = $purchaseOrder->payment_terms;
            $this->remarks = $purchaseOrder->remarks;
            $this->lines = $purchaseOrder->items->map(fn ($i) => [
                'id' => $i->id,
                'item_id' => $i->item_id,
                'description' => $i->description,
                'qty' => (string) (float) $i->qty,
                'rate' => (string) (float) $i->rate,
            ])->all();
        } else {
            $this->lines = [$this->emptyLine()];
        }
    }

    private function emptyLine(): array
    {
        return ['id' => null, 'item_id' => null, 'description' => null, 'qty' => '', 'rate' => ''];
    }

    public function addLine(): void
    {
        $this->lines[] = $this->emptyLine();
    }

    public function removeLine(int $index): void
    {
        if (count($this->lines) <= 1) {
            return;
        }

        $lineId = $this->lines[$index]['id'] ?? null;
        if ($lineId && \App\Models\InventoryTransaction::where('purchase_order_item_id', $lineId)->exists()) {
            $this->addError('lines', 'This line already has stock receipts and cannot be removed.');

            return;
        }

        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function getTotalProperty(): float
    {
        $total = 0.0;
        foreach ($this->lines as $line) {
            $total += (float) ($line['qty'] ?: 0) * (float) ($line['rate'] ?: 0);
        }

        return $total;
    }

    public function save()
    {
        $this->validate([
            'po_no' => ['required', 'string', 'max:50', Rule::unique('purchase_orders', 'po_no')->ignore($this->poId)],
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'sales_order_id' => ['nullable', 'integer', Rule::exists('sales_orders', 'id')],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'status' => ['required', Rule::in(array_keys(PurchaseOrder::STATUSES))],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', Rule::exists('items', 'id')],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.rate' => ['required', 'numeric', 'min:0'],
        ], [], [
            'lines.*.item_id' => 'item',
            'lines.*.qty' => 'quantity',
            'lines.*.rate' => 'rate',
        ]);

        $itemIds = array_column($this->lines, 'item_id');
        if (count($itemIds) !== count(array_unique($itemIds))) {
            $this->addError('lines', 'The same item appears on more than one line. Combine them into one line.');

            return;
        }

        $header = [
            'po_no' => trim($this->po_no),
            'supplier_id' => $this->supplier_id,
            'sales_order_id' => $this->sales_order_id ?: null,
            'order_date' => $this->order_date,
            'expected_date' => $this->expected_date ?: null,
            'status' => $this->status,
            'payment_terms' => $this->payment_terms,
            'remarks' => $this->remarks,
            'updated_by' => auth()->id(),
        ];

        try {
            $this->withSubmissionGuard('purchase-order', function () use ($header) {
                if ($this->poId) {
                    $po = PurchaseOrder::findOrFail($this->poId);
                    $po->update($header);
                } else {
                    $po = PurchaseOrder::create($header + ['created_by' => auth()->id()]);
                }

                $existingIds = $po->items()->pluck('id')->all();

                $keptIds = [];
                foreach ($this->lines as $line) {
                    $lineId = in_array((int) ($line['id'] ?? 0), $existingIds, true) ? (int) $line['id'] : null;
                    $saved = $po->items()->updateOrCreate(
                        ['id' => $lineId],
                        [
                            'item_id' => $line['item_id'],
                            'description' => $line['description'] ?: null,
                            'qty' => $line['qty'],
                            'rate' => $line['rate'],
                        ],
                    );
                    $keptIds[] = $saved->id;
                }

                $removed = $po->items()->whereNotIn('id', $keptIds)->get();
                foreach ($removed as $line) {
                    if ($line->receipts()->exists()) {
                        throw new RuntimeException('A removed line already has stock receipts and cannot be deleted.');
                    }
                    $line->delete();
                }
            });
        } catch (DuplicateSubmissionException) {
            $this->addError('lines', 'This purchase order was already submitted.');

            return;
        } catch (RuntimeException $e) {
            $this->addError('lines', $e->getMessage());

            return;
        }

        session()->flash('flash', ['type' => 'success', 'message' => $this->poId ? 'Purchase order updated.' : 'Purchase order created.']);

        return $this->redirect(route('purchase-orders.manage'), navigate: true);
    }

    public function with(): array
    {
        return [
            'suppliers' => Supplier::active()->orderBy('name')->get(['id', 'name']),
            'salesOrders' => SalesOrder::inProgress()->orderBy('order_no')->get(['id', 'order_no']),
            'items' => Item::active()->orderBy('category')->orderBy('name')->get(['id', 'name', 'code', 'uom']),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">{{ $poId ? 'Edit Purchase Order' : 'New Purchase Order' }}</flux:heading>

    <form wire:submit="save" class="flex flex-col gap-6">
        <flux:card class="flex flex-col gap-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <flux:field>
                    <flux:label>PO #</flux:label>
                    <flux:input wire:model="po_no" placeholder="e.g. PO-2026-001" />
                    <flux:error name="po_no" />
                </flux:field>
                <flux:field>
                    <flux:label>Supplier</flux:label>
                    <flux:select wire:model="supplier_id">
                        <flux:select.option value="">Select supplier…</flux:select.option>
                        @foreach ($suppliers as $s)
                            <flux:select.option value="{{ $s->id }}">{{ $s->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="supplier_id" />
                </flux:field>
                <flux:field>
                    <flux:label>For Sales Order (optional)</flux:label>
                    <flux:select wire:model="sales_order_id">
                        <flux:select.option value="">— General stock —</flux:select.option>
                        @foreach ($salesOrders as $so)
                            <flux:select.option value="{{ $so->id }}">{{ $so->order_no }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="sales_order_id" />
                </flux:field>
                <flux:field>
                    <flux:label>Status</flux:label>
                    <flux:select wire:model="status">
                        @foreach (\App\Models\PurchaseOrder::STATUSES as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="status" />
                </flux:field>
                <flux:field>
                    <flux:label>Order Date</flux:label>
                    <flux:input type="date" wire:model="order_date" />
                    <flux:error name="order_date" />
                </flux:field>
                <flux:field>
                    <flux:label>Expected Delivery</flux:label>
                    <flux:input type="date" wire:model="expected_date" />
                    <flux:error name="expected_date" />
                </flux:field>
                <flux:field>
                    <flux:label>Payment Terms</flux:label>
                    <flux:input wire:model="payment_terms" placeholder="Cash / Advance / 30 days credit…" />
                    <flux:error name="payment_terms" />
                </flux:field>
                <flux:field>
                    <flux:label>Remarks</flux:label>
                    <flux:input wire:model="remarks" />
                    <flux:error name="remarks" />
                </flux:field>
            </div>
        </flux:card>

        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">PO Lines</flux:heading>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Item</th>
                            <th class="py-2 pr-2">Description</th>
                            <th class="py-2 pr-2 text-right">Qty</th>
                            <th class="py-2 pr-2 text-right">Rate (৳)</th>
                            <th class="py-2 pr-2 text-right">Amount (৳)</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $i => $line)
                            <tr wire:key="line-{{ $i }}" class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pr-2 min-w-48">
                                    <flux:select wire:model="lines.{{ $i }}.item_id" size="sm">
                                        <flux:select.option value="">Select item…</flux:select.option>
                                        @foreach ($items as $item)
                                            <flux:select.option value="{{ $item->id }}">{{ $item->name }} ({{ $item->uom }})</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </td>
                                <td class="py-2 pr-2 min-w-40">
                                    <flux:input size="sm" wire:model="lines.{{ $i }}.description" />
                                </td>
                                <td class="py-2 pr-2 min-w-24">
                                    <flux:input type="number" step="0.01" size="sm" wire:model.live="lines.{{ $i }}.qty" class="text-right" />
                                </td>
                                <td class="py-2 pr-2 min-w-28">
                                    <flux:input type="number" step="0.01" size="sm" wire:model.live="lines.{{ $i }}.rate" class="text-right" />
                                </td>
                                <td class="py-2 pr-2 text-right tabular-nums">
                                    {{ number_format((float) ($line['qty'] ?: 0) * (float) ($line['rate'] ?: 0), 2) }}
                                </td>
                                <td class="py-2">
                                    <flux:button size="sm" variant="ghost" icon="x-mark" type="button" wire:click="removeLine({{ $i }})" aria-label="Remove line" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-medium">
                            <td colspan="4" class="py-2 pr-2">Total</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($this->total, 2) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <flux:error name="lines" />

            <flux:button type="button" variant="ghost" icon="plus" wire:click="addLine" class="self-start">Add Line</flux:button>
        </flux:card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <flux:button href="{{ route('purchase-orders.manage') }}" wire:navigate variant="ghost" class="w-full sm:w-auto">Cancel</flux:button>
            <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">Save PO</flux:button>
        </div>
    </form>
</div>
