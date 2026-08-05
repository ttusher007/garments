<?php

use App\Exceptions\DuplicateSubmissionException;
use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\PreventsDoubleSubmission;
use App\Livewire\Concerns\RestrictsEntryDate;
use App\Models\Item;
use App\Models\ProductionUnit;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Services\InventoryService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Stock Entry')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, PreventsDoubleSubmission, RestrictsEntryDate;

    public string $type = 'receipt';
    public string $date = '';
    public ?int $purchase_order_id = null;   // receipts: optional PO to receive against
    public ?int $sales_order_id = null;      // issues: optional order the material goes to
    public ?int $production_unit_id = null;  // issues: optional destination unit

    /** @var array<int, array{item_id:?int, qty:string, rate:string, purchase_order_item_id:?int, remarks:?string}> */
    public array $rows = [];

    public function mount(): void
    {
        $this->authorizePage('inventory.entry');
        $this->newSubmissionToken();
        $this->date = $this->defaultEntryDate();
        $this->rows = [$this->emptyRow()];
    }

    private function emptyRow(): array
    {
        return ['item_id' => null, 'qty' => '', 'rate' => '', 'purchase_order_item_id' => null, 'remarks' => null];
    }

    public function updatedType(): void
    {
        $this->reset(['purchase_order_id', 'sales_order_id', 'production_unit_id']);
        $this->rows = [$this->emptyRow()];
        $this->resetValidation();
    }

    public function updatedDate(): void
    {
        $this->enforceTodayEntryDate('date');
    }

    /** Selecting a PO pre-fills the grid with its outstanding lines. */
    public function updatedPurchaseOrderId(): void
    {
        if (! $this->purchase_order_id) {
            $this->rows = [$this->emptyRow()];

            return;
        }

        $po = PurchaseOrder::with(['items.item', 'items.receipts'])->find($this->purchase_order_id);
        $this->rows = $po
            ? $po->items->map(function ($line) {
                $outstanding = max(0, (float) $line->qty - (float) $line->receipts->where('type', 'receipt')->sum('qty'));

                return [
                    'item_id' => $line->item_id,
                    'qty' => $outstanding > 0 ? (string) $outstanding : '',
                    'rate' => (string) (float) $line->rate,
                    'purchase_order_item_id' => $line->id,
                    'remarks' => null,
                ];
            })->all()
            : [$this->emptyRow()];
    }

    public function addRow(): void
    {
        $this->rows[] = $this->emptyRow();
    }

    public function removeRow(int $index): void
    {
        if (count($this->rows) <= 1) {
            return;
        }
        unset($this->rows[$index]);
        $this->rows = array_values($this->rows);
    }

    public function save(InventoryService $service)
    {
        $this->validate([
            'type' => ['required', 'in:receipt,issue,adjustment'],
            ...$this->entryDateRules('date'),
        ]);

        try {
            $saved = $this->withSubmissionGuard('inventory-entry', fn () => $service->saveRows(
                $this->type,
                $this->date,
                $this->rows,
                auth()->id(),
                $this->type === 'issue' ? $this->sales_order_id : null,
                $this->type === 'issue' ? $this->production_unit_id : null,
            ));
        } catch (DuplicateSubmissionException) {
            $this->addError('rows', 'This entry was already submitted.');

            return;
        } catch (RuntimeException $e) {
            $this->addError('rows', $e->getMessage());

            return;
        }

        $this->rows = [$this->emptyRow()];
        $this->reset(['purchase_order_id']);
        $this->notify("Stock {$this->type} saved — {$saved} row(s).");
    }

    public function with(): array
    {
        return [
            'items' => Item::active()->orderBy('category')->orderBy('name')->get(['id', 'name', 'code', 'uom']),
            'openPos' => PurchaseOrder::receivable()->with('supplier')->orderBy('po_no')->get(),
            'salesOrders' => SalesOrder::inProgress()->orderBy('order_no')->get(['id', 'order_no']),
            'units' => ProductionUnit::active()->orderBy('type')->orderBy('name')->get(['id', 'name']),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Stock Entry</flux:heading>
        <flux:subheading>Receive material from suppliers, issue to production, or adjust stock.</flux:subheading>
    </div>

    <form wire:submit="save" class="flex flex-col gap-6">
        <flux:card class="flex flex-col gap-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <flux:field>
                    <flux:label>Entry Type</flux:label>
                    <flux:select wire:model.live="type">
                        <flux:select.option value="receipt">Receive (In)</flux:select.option>
                        <flux:select.option value="issue">Issue to Production (Out)</flux:select.option>
                        <flux:select.option value="adjustment">Adjustment (+/−)</flux:select.option>
                    </flux:select>
                </flux:field>
                <flux:field>
                    <flux:label>Date</flux:label>
                    <flux:input type="date" wire:model.live="date" :disabled="! $this->canChangeEntryDate" />
                    <flux:error name="date" />
                </flux:field>
                @if ($type === 'receipt')
                    <flux:field class="sm:col-span-2">
                        <flux:label>Against Purchase Order (optional)</flux:label>
                        <flux:select wire:model.live="purchase_order_id">
                            <flux:select.option value="">— Direct receipt —</flux:select.option>
                            @foreach ($openPos as $po)
                                <flux:select.option value="{{ $po->id }}">{{ $po->po_no }} — {{ $po->supplier->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </flux:field>
                @elseif ($type === 'issue')
                    <flux:field>
                        <flux:label>For Order (optional)</flux:label>
                        <flux:select wire:model="sales_order_id">
                            <flux:select.option value="">— General —</flux:select.option>
                            @foreach ($salesOrders as $so)
                                <flux:select.option value="{{ $so->id }}">{{ $so->order_no }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </flux:field>
                    <flux:field>
                        <flux:label>To Unit (optional)</flux:label>
                        <flux:select wire:model="production_unit_id">
                            <flux:select.option value="">— Not set —</flux:select.option>
                            @foreach ($units as $u)
                                <flux:select.option value="{{ $u->id }}">{{ $u->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </flux:field>
                @endif
            </div>
        </flux:card>

        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">Item Rows</flux:heading>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Item</th>
                            <th class="py-2 pr-2 text-right">Qty {{ $type === 'adjustment' ? '(+/−)' : '' }}</th>
                            @if ($type === 'receipt')
                                <th class="py-2 pr-2 text-right">Rate (৳)</th>
                            @endif
                            <th class="py-2 pr-2">Remarks</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $i => $row)
                            <tr wire:key="inv-row-{{ $type }}-{{ $i }}" class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pr-2 min-w-52">
                                    <flux:select wire:model="rows.{{ $i }}.item_id" size="sm">
                                        <flux:select.option value="">Select item…</flux:select.option>
                                        @foreach ($items as $item)
                                            <flux:select.option value="{{ $item->id }}">{{ $item->name }} ({{ $item->uom }})</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </td>
                                <td class="py-2 pr-2 min-w-24">
                                    <flux:input type="number" step="0.01" size="sm" wire:model="rows.{{ $i }}.qty" class="text-right" />
                                </td>
                                @if ($type === 'receipt')
                                    <td class="py-2 pr-2 min-w-28">
                                        <flux:input type="number" step="0.01" size="sm" wire:model="rows.{{ $i }}.rate" class="text-right" />
                                    </td>
                                @endif
                                <td class="py-2 pr-2 min-w-36">
                                    <flux:input size="sm" wire:model="rows.{{ $i }}.remarks" />
                                </td>
                                <td class="py-2">
                                    <flux:button size="sm" variant="ghost" icon="x-mark" type="button" wire:click="removeRow({{ $i }})" aria-label="Remove row" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <flux:error name="rows" />

            <flux:button type="button" variant="ghost" icon="plus" wire:click="addRow" class="self-start">Add Row</flux:button>
        </flux:card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">Save Entry</flux:button>
        </div>
    </form>
</div>
