<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\InventoryTransaction;
use App\Models\Item;
use App\Services\InventoryReportService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Item Movements')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts;

    public ?int $item_id = null;
    public string $from = '';
    public string $to = '';

    public function mount(): void
    {
        $this->authorizePage('inventory.reports');
        $this->from = now()->startOfMonth()->toDateString();
        $this->to = now()->toDateString();
    }

    public function deleteTransaction(int $id): void
    {
        // Correcting a mistaken entry is a super-admin action, like editing old vouchers.
        abort_unless(auth()->user()->isSuperAdmin(), 403);

        $txn = InventoryTransaction::findOrFail($id);
        $txn->delete();

        app(\App\Services\AccountingIntegrationService::class)
            ->removeForSource(\App\Services\AccountingIntegrationService::SOURCE_RECEIPT, $txn->id);

        if ($txn->purchase_order_item_id) {
            $poItem = \App\Models\PurchaseOrderItem::with('purchaseOrder')->find($txn->purchase_order_item_id);
            if ($poItem) {
                app(\App\Services\InventoryService::class)->refreshPoStatus($poItem->purchaseOrder);
            }
        }

        $this->notify('Transaction deleted.');
    }

    public function with(InventoryReportService $service): array
    {
        return [
            'items' => Item::orderBy('category')->orderBy('name')->get(['id', 'name', 'code', 'uom']),
            'ledger' => $this->item_id
                ? $service->itemMovements($this->item_id, $this->from ?: null, $this->to ?: null)
                : null,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">Item Movements</flux:heading>

    <flux:card>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <flux:field>
                <flux:label>Item</flux:label>
                <flux:select wire:model.live="item_id">
                    <flux:select.option value="">Select an item…</flux:select.option>
                    @foreach ($items as $item)
                        <flux:select.option value="{{ $item->id }}">{{ $item->name }} ({{ $item->code }})</flux:select.option>
                    @endforeach
                </flux:select>
            </flux:field>
            <flux:field>
                <flux:label>From</flux:label>
                <flux:input type="date" wire:model.live="from" />
            </flux:field>
            <flux:field>
                <flux:label>To</flux:label>
                <flux:input type="date" wire:model.live="to" />
            </flux:field>
        </div>
    </flux:card>

    @if ($ledger)
        <flux:card class="flex flex-col gap-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:heading size="sm">{{ $ledger['item']->name }} — movements ({{ $ledger['item']->uom }})</flux:heading>
                <flux:text class="text-sm text-zinc-500">Opening: <span class="font-semibold tabular-nums">{{ number_format($ledger['opening'], 2) }}</span></flux:text>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Date</th>
                            <th class="py-2 pr-2">Type</th>
                            <th class="py-2 pr-2">Reference</th>
                            <th class="py-2 pr-2 text-right">In</th>
                            <th class="py-2 pr-2 text-right">Out</th>
                            <th class="py-2 pr-2 text-right">Balance</th>
                            @if (auth()->user()->isSuperAdmin())
                                <th></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($ledger['rows'] as $row)
                            <tr class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pr-2 whitespace-nowrap">{{ $row->date->format('d-M-Y') }}</td>
                                <td class="py-2 pr-2">
                                    <flux:badge :color="['receipt' => 'lime', 'issue' => 'blue', 'adjustment' => 'amber'][$row->type] ?? 'zinc'" size="sm">{{ $row->typeLabel() }}</flux:badge>
                                </td>
                                <td class="py-2 pr-2">
                                    @if ($row->purchaseOrderItem)
                                        PO {{ $row->purchaseOrderItem->purchaseOrder->po_no }} ({{ $row->purchaseOrderItem->purchaseOrder->supplier->name }})
                                    @elseif ($row->salesOrder)
                                        Order {{ $row->salesOrder->order_no }}{{ $row->unit ? ' → '.$row->unit->name : '' }}
                                    @elseif ($row->unit)
                                        → {{ $row->unit->name }}
                                    @else
                                        {{ $row->remarks ?: '—' }}
                                    @endif
                                </td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ $row->signedQty() > 0 ? number_format($row->qty, 2) : '' }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ $row->signedQty() < 0 ? number_format(abs($row->signedQty()), 2) : '' }}</td>
                                <td class="py-2 pr-2 text-right font-medium tabular-nums">{{ number_format($row->balance, 2) }}</td>
                                @if (auth()->user()->isSuperAdmin())
                                    <td class="py-2 text-right">
                                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteTransaction({{ $row->id }})" wire:confirm="Delete this stock transaction?" aria-label="Delete" />
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-4 text-center text-zinc-500">No movements in this period.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="font-medium">
                            <td colspan="5" class="py-2 pr-2 text-right">Closing balance</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($ledger['closing'], 2) }}</td>
                            @if (auth()->user()->isSuperAdmin())<td></td>@endif
                        </tr>
                    </tfoot>
                </table>
            </div>
        </flux:card>
    @endif
</div>
