<?php

namespace App\Services;

use App\Models\AccountGroup;
use App\Models\Buyer;
use App\Models\DeliveryChallan;
use App\Models\InventoryTransaction;
use App\Models\Journal;
use App\Models\Ledger;
use App\Models\Setting;
use App\Models\Supplier;

/**
 * Auto-posts double-entry vouchers from operational documents when enabled on the
 * Integration Settings page:
 *
 * - Stock receipt against a PO → Dr Purchases, Cr the supplier's party ledger
 *   (one voucher per receipt row, source 'stock-receipt', so deleting the row
 *   cleanly removes its voucher). Direct receipts without a PO are not posted —
 *   there is no supplier to credit.
 * - Delivery challan → Dr the buyer's party ledger, Cr Sales, valued at
 *   shipped qty × USD price × the order's usd_rate. Skipped when usd_rate is unset.
 *
 * Supplier/buyer party ledgers are auto-created in the mapped branch under the
 * system Sundry Creditors / Sundry Debtors groups. Payments and receipts against
 * those ledgers stay manual (Payment/Receipt vouchers), as they should.
 */
class AccountingIntegrationService
{
    public const SOURCE_RECEIPT = 'stock-receipt';

    public const SOURCE_CHALLAN = 'delivery-challan';

    public function __construct(private JournalService $journals) {}

    public function enabled(): bool
    {
        return Setting::get('integration.auto_post') === '1'
            && $this->branchId() !== null
            && $this->purchasesLedger() !== null
            && $this->salesLedger() !== null;
    }

    public function branchId(): ?int
    {
        $id = Setting::get('integration.branch_id');

        return $id ? (int) $id : null;
    }

    public function purchasesLedger(): ?Ledger
    {
        return $this->mappedLedger('integration.purchases_ledger_id');
    }

    public function salesLedger(): ?Ledger
    {
        return $this->mappedLedger('integration.sales_ledger_id');
    }

    private function mappedLedger(string $key): ?Ledger
    {
        $id = Setting::get($key);
        if (! $id || ! $this->branchId()) {
            return null;
        }

        return Ledger::where('id', (int) $id)->where('branch_id', $this->branchId())->first();
    }

    public function postStockReceipt(InventoryTransaction $txn): ?Journal
    {
        if (! $this->enabled() || $txn->type !== 'receipt' || $txn->rate === null || ! $txn->purchase_order_item_id) {
            return null;
        }

        $txn->loadMissing(['item', 'purchaseOrderItem.purchaseOrder.supplier']);
        $supplier = $txn->purchaseOrderItem?->purchaseOrder?->supplier;
        $amount = round((float) $txn->qty * (float) $txn->rate, 2);

        if (! $supplier || $amount <= 0) {
            return null;
        }

        return $this->journals->post([
            'branch_id' => $this->branchId(),
            'voucher_type' => 'journal',
            'date' => $txn->date->toDateString(),
            'reference' => $txn->purchaseOrderItem->purchaseOrder->po_no,
            'narration' => sprintf('Material receipt — %s %s %s @ %s (PO %s)',
                number_format((float) $txn->qty, 2), $txn->item->uom, $txn->item->name,
                number_format((float) $txn->rate, 2), $txn->purchaseOrderItem->purchaseOrder->po_no),
            'source' => self::SOURCE_RECEIPT,
            'source_id' => $txn->id,
        ], [
            ['ledger_id' => $this->purchasesLedger()->id, 'debit' => $amount, 'credit' => 0],
            ['ledger_id' => $this->supplierLedger($supplier)->id, 'debit' => 0, 'credit' => $amount],
        ], $txn->created_by);
    }

    public function postChallan(DeliveryChallan $challan): ?Journal
    {
        // Re-posting replaces any earlier voucher for this challan.
        $this->removeForSource(self::SOURCE_CHALLAN, $challan->id);

        if (! $this->enabled()) {
            return null;
        }

        $challan->loadMissing(['salesOrder.buyer', 'buyer', 'items.orderItem']);
        $order = $challan->salesOrder;
        $buyer = $challan->effectiveBuyer();

        if ($order->usd_rate === null || ! $buyer) {
            return null;
        }

        $amountUsd = $challan->items->sum(fn ($line) => $line->qty * (float) $line->orderItem->unit_price);
        $amount = round($amountUsd * (float) $order->usd_rate, 2);

        if ($amount <= 0) {
            return null;
        }

        return $this->journals->post([
            'branch_id' => $this->branchId(),
            'voucher_type' => 'journal',
            'date' => $challan->date->toDateString(),
            'reference' => $challan->challan_no,
            'narration' => sprintf('Sales — challan %s, order %s, %s pcs (US$ %s @ %s)',
                $challan->challan_no, $order->order_no, number_format($challan->totalQty()),
                number_format($amountUsd, 2), number_format((float) $order->usd_rate, 2)),
            'source' => self::SOURCE_CHALLAN,
            'source_id' => $challan->id,
        ], [
            ['ledger_id' => $this->buyerLedger($buyer)->id, 'debit' => $amount, 'credit' => 0],
            ['ledger_id' => $this->salesLedger()->id, 'debit' => 0, 'credit' => $amount],
        ], $challan->updated_by ?? $challan->created_by);
    }

    /** Delete the auto voucher tied to an operational record (no-op when none exists). */
    public function removeForSource(string $source, int $sourceId): void
    {
        Journal::where('source', $source)->where('source_id', $sourceId)->get()
            ->each(fn (Journal $journal) => $this->journals->delete($journal));
    }

    public function supplierLedger(Supplier $supplier): Ledger
    {
        return $this->partyLedger($supplier->name, 'AG-SUNDRY-CREDITORS', 'cr');
    }

    public function buyerLedger(Buyer $buyer): Ledger
    {
        return $this->partyLedger($buyer->name, 'AG-SUNDRY-DEBTORS', 'dr');
    }

    private function partyLedger(string $name, string $groupCode, string $openingType): Ledger
    {
        $group = AccountGroup::where('code', $groupCode)->firstOrFail();

        return Ledger::firstOrCreate(
            ['branch_id' => $this->branchId(), 'name' => $name],
            [
                'account_group_id' => $group->id,
                'opening_balance' => 0,
                'opening_balance_type' => $openingType,
                'is_active' => true,
            ],
        );
    }
}
