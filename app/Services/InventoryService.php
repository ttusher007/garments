<?php

namespace App\Services;

use App\Models\InventoryTransaction;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use RuntimeException;

/**
 * Write side of the raw-material stock ledger: receipts (optionally against a PO line),
 * issues to production, and adjustments. Receiving against a PO also rolls the PO status
 * forward (issued → partially_received → received).
 */
class InventoryService
{
    public function __construct(private AccountingIntegrationService $integration) {}

    /**
     * @param  array<int, array{item_id:?int, qty:mixed, rate:mixed, purchase_order_item_id:?int, remarks:?string}>  $rows
     * @return int rows saved
     */
    public function saveRows(string $type, string $date, array $rows, int $userId, ?int $salesOrderId = null, ?int $unitId = null): int
    {
        $rows = collect($rows)
            ->reject(fn ($row) => empty($row['item_id']) && (float) ($row['qty'] ?? 0) == 0.0)
            ->values()
            ->all();

        if ($rows === []) {
            throw new RuntimeException('Nothing to save — add at least one item row.');
        }

        $touchedPoIds = [];
        $saved = 0;

        foreach ($rows as $i => $row) {
            $line = $i + 1;
            $qty = (float) ($row['qty'] ?? 0);

            if (empty($row['item_id']) || ! Item::whereKey($row['item_id'])->exists()) {
                throw new RuntimeException("Row {$line}: select an item.");
            }

            if ($type === 'adjustment' ? $qty == 0.0 : $qty <= 0) {
                throw new RuntimeException("Row {$line}: quantity must be ".($type === 'adjustment' ? 'non-zero.' : 'greater than zero.'));
            }

            $poItemId = $row['purchase_order_item_id'] ?? null;
            if ($poItemId) {
                $poItem = PurchaseOrderItem::with('purchaseOrder')->find($poItemId);
                if (! $poItem || (int) $poItem->item_id !== (int) $row['item_id']) {
                    throw new RuntimeException("Row {$line}: the PO line does not match the selected item.");
                }
                $touchedPoIds[] = $poItem->purchase_order_id;
            }

            if ($type === 'issue') {
                $stock = $this->stockOnHand((int) $row['item_id']);
                if ($qty > $stock + 0.001) {
                    $item = Item::find($row['item_id']);
                    throw new RuntimeException("Row {$line}: only ".number_format($stock, 2)." {$item->uom} of {$item->name} in stock.");
                }
            }

            $txn = InventoryTransaction::create([
                'date' => $date,
                'type' => $type,
                'item_id' => $row['item_id'],
                'qty' => $qty,
                'rate' => $type === 'receipt' ? ($row['rate'] ?: null) : null,
                'purchase_order_item_id' => $type === 'receipt' ? $poItemId : null,
                'sales_order_id' => $salesOrderId,
                'production_unit_id' => $unitId,
                'remarks' => $row['remarks'] ?? null,
                'created_by' => $userId,
            ]);
            $this->integration->postStockReceipt($txn);
            $saved++;
        }

        foreach (array_unique($touchedPoIds) as $poId) {
            $this->refreshPoStatus(PurchaseOrder::findOrFail($poId));
        }

        return $saved;
    }

    public function stockOnHand(int $itemId): float
    {
        return (float) InventoryTransaction::where('item_id', $itemId)
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'issue' THEN -qty ELSE qty END), 0) as stock")
            ->value('stock');
    }

    /** Roll a PO's status forward based on how much of each line has been received. */
    public function refreshPoStatus(PurchaseOrder $po): void
    {
        if (in_array($po->status, ['draft', 'cancelled'], true)) {
            return;
        }

        $lines = $po->items()->with('receipts')->get();
        $anyReceived = false;
        $allReceived = $lines->isNotEmpty();

        foreach ($lines as $lineItem) {
            $received = (float) $lineItem->receipts->where('type', 'receipt')->sum('qty');
            if ($received > 0) {
                $anyReceived = true;
            }
            if ($received + 0.001 < (float) $lineItem->qty) {
                $allReceived = false;
            }
        }

        $po->update(['status' => $allReceived ? 'received' : ($anyReceived ? 'partially_received' : 'issued')]);
    }
}
