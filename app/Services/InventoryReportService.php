<?php

namespace App\Services;

use App\Models\InventoryTransaction;
use App\Models\Item;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read side of inventory: raw-material stock, item movement ledgers, and the
 * finished-goods position (packed by production vs shipped on challans).
 */
class InventoryReportService
{
    /**
     * Current stock per item: total in (receipts + adjustments), out (issues), balance and
     * value at the latest receipt rate. Includes zero-stock items so shortages are visible.
     */
    public function stockSummary(?string $category = null): Collection
    {
        return Item::query()
            ->active()
            ->when($category, fn ($q) => $q->where('category', $category))
            ->leftJoin('inventory_transactions as t', 't.item_id', '=', 'items.id')
            ->groupBy('items.id', 'items.name', 'items.code', 'items.category', 'items.uom')
            ->selectRaw("items.id, items.name, items.code, items.category, items.uom,
                COALESCE(SUM(CASE WHEN t.type = 'receipt' THEN t.qty ELSE 0 END), 0) as total_in,
                COALESCE(SUM(CASE WHEN t.type = 'issue' THEN t.qty ELSE 0 END), 0) as total_out,
                COALESCE(SUM(CASE WHEN t.type = 'adjustment' THEN t.qty ELSE 0 END), 0) as total_adjusted,
                COALESCE(SUM(CASE WHEN t.type = 'issue' THEN -t.qty ELSE t.qty END), 0) as stock")
            ->orderBy('items.category')
            ->orderBy('items.name')
            ->get()
            ->map(function ($row) {
                $row->last_rate = (float) (InventoryTransaction::where('item_id', $row->id)
                    ->where('type', 'receipt')->whereNotNull('rate')
                    ->latest('date')->latest('id')->value('rate') ?? 0);
                $row->stock_value = round((float) $row->stock * $row->last_rate, 2);

                return $row;
            });
    }

    /** Movement ledger for one item with a running balance. */
    public function itemMovements(int $itemId, ?string $from, ?string $to): array
    {
        $item = Item::findOrFail($itemId);

        $opening = (float) InventoryTransaction::where('item_id', $itemId)
            ->when($from, fn ($q) => $q->whereDate('date', '<', $from))
            ->when(! $from, fn ($q) => $q->whereRaw('1 = 0'))
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'issue' THEN -qty ELSE qty END), 0) as s")
            ->value('s');

        $rows = InventoryTransaction::with(['purchaseOrderItem.purchaseOrder.supplier', 'salesOrder', 'unit', 'creator'])
            ->where('item_id', $itemId)
            ->between($from, $to)
            ->orderBy('date')->orderBy('id')
            ->get();

        $running = $opening;
        foreach ($rows as $row) {
            $running += $row->signedQty();
            $row->balance = $running;
        }

        return [
            'item' => $item,
            'opening' => $opening,
            'rows' => $rows,
            'closing' => $running,
        ];
    }

    /**
     * Finished-goods position per order item of in-progress/shipped orders: packed
     * (good qty at the finished-goods stage), shipped (challan qty) and stock in hand.
     */
    public function finishedGoodsStock(?int $salesOrderId = null): Collection
    {
        $fgStageIds = DB::table('production_stages')->where('is_finished_goods', true)->pluck('id');

        return DB::table('sales_order_items as soi')
            ->join('sales_orders as so', 'so.id', '=', 'soi.sales_order_id')
            ->join('styles as s', 's.id', '=', 'soi.style_id')
            ->leftJoin('colors as c', 'c.id', '=', 'soi.color_id')
            ->leftJoin('buyers as b', 'b.id', '=', 'so.buyer_id')
            ->when($salesOrderId, fn ($q) => $q->where('so.id', $salesOrderId))
            ->whereNotIn('so.status', ['cancelled'])
            ->selectRaw("soi.id as item_id, soi.description, soi.order_qty, s.style_no, c.name as color_name,
                so.order_no, so.status, COALESCE(b.name, 'Own Brand') as buyer_name,
                (SELECT COALESCE(SUM(pe.good_qty), 0) FROM production_entries pe
                    WHERE pe.sales_order_item_id = soi.id
                    AND pe.production_stage_id IN (".($fgStageIds->isEmpty() ? '0' : $fgStageIds->implode(',')).')) as packed_qty,
                (SELECT COALESCE(SUM(dci.qty), 0) FROM delivery_challan_items dci
                    WHERE dci.sales_order_item_id = soi.id) as shipped_qty')
            ->orderBy('so.order_no')
            ->get()
            ->map(function ($row) {
                $row->fg_stock = (int) $row->packed_qty - (int) $row->shipped_qty;

                return $row;
            });
    }

    /**
     * How many pieces of an order item can still go on a challan
     * (packed at the FG stage minus already shipped, excluding one challan when editing).
     */
    public function shippableQty(int $orderItemId, ?int $excludeChallanId = null): int
    {
        $packed = (int) DB::table('production_entries as pe')
            ->join('production_stages as ps', 'ps.id', '=', 'pe.production_stage_id')
            ->where('pe.sales_order_item_id', $orderItemId)
            ->where('ps.is_finished_goods', true)
            ->sum('pe.good_qty');

        $shipped = (int) DB::table('delivery_challan_items')
            ->where('sales_order_item_id', $orderItemId)
            ->when($excludeChallanId, fn ($q) => $q->where('delivery_challan_id', '!=', $excludeChallanId))
            ->sum('qty');

        return $packed - $shipped;
    }
}
