<?php

namespace App\Services;

use App\Models\SalesOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Order-wise costing & profitability, computed directly from operational data:
 *
 * - Revenue: challan-shipped pieces × USD unit price, converted to BDT at the order's
 *   usd_rate (order value shown alongside for the full-order view).
 * - Material cost: stock ISSUED to the order, valued at each item's weighted-average
 *   receipt rate. Receipts against order-tagged POs are not costed directly — they enter
 *   stock first and are counted when issued, which avoids double counting.
 * - Subcontract cost: the order's fixed BDT/pc rate × good pieces recorded at
 *   subcontract-applicable finished stages (the "Subcontract Receipt" flow).
 *
 * Overheads (rent, salaries, utilities) live in the accounting module and are not
 * allocated per order here — this is a gross-margin view.
 */
class OrderCostingService
{
    private ?array $avgRatesCache = null;

    /** Weighted-average receipt rate per item id (total receipt value / total receipt qty). */
    private function avgRates(): array
    {
        return $this->avgRatesCache ??= DB::table('inventory_transactions')
            ->where('type', 'receipt')
            ->whereNotNull('rate')
            ->groupBy('item_id')
            ->selectRaw('item_id, SUM(qty * rate) / NULLIF(SUM(qty), 0) as avg_rate')
            ->pluck('avg_rate', 'item_id')
            ->map(fn ($r) => (float) $r)
            ->all();
    }

    /**
     * One summary row per order: value, shipped revenue, material & subcontract cost,
     * gross profit and margin. BDT figures are null when the order has no usd_rate.
     */
    public function summary(): Collection
    {
        $orders = SalesOrder::with(['buyer', 'items'])
            ->whereNotIn('status', ['cancelled'])
            ->latest('order_date')->latest('id')
            ->get();

        return $orders->map(fn (SalesOrder $order) => $this->costOrder($order));
    }

    /** Full breakdown for one order: summary row plus per-item material issue lines. */
    public function detail(int $salesOrderId): array
    {
        $order = SalesOrder::with(['buyer', 'items.style', 'productionUnit'])->findOrFail($salesOrderId);
        $avgRates = $this->avgRates();

        $materialLines = DB::table('inventory_transactions as t')
            ->join('items as i', 'i.id', '=', 't.item_id')
            ->where('t.sales_order_id', $order->id)
            ->where('t.type', 'issue')
            ->groupBy('t.item_id', 'i.name', 'i.code', 'i.uom')
            ->selectRaw('t.item_id, i.name, i.code, i.uom, SUM(t.qty) as qty')
            ->orderBy('i.name')
            ->get()
            ->map(function ($row) use ($avgRates) {
                $row->avg_rate = $avgRates[$row->item_id] ?? 0.0;
                $row->amount = round((float) $row->qty * $row->avg_rate, 2);

                return $row;
            });

        return [
            'order' => $order,
            'summary' => $this->costOrder($order),
            'material_lines' => $materialLines,
        ];
    }

    private function goodQtyAtStage(int $salesOrderId, callable $stageFilter): int
    {
        return (int) DB::table('production_entries as pe')
            ->join('production_stages as ps', 'ps.id', '=', 'pe.production_stage_id')
            ->join('sales_order_items as soi', 'soi.id', '=', 'pe.sales_order_item_id')
            ->where('soi.sales_order_id', $salesOrderId)
            ->tap(fn ($q) => $stageFilter($q))
            ->sum('pe.good_qty');
    }

    private function costOrder(SalesOrder $order): object
    {
        $avgRates = $this->avgRates();

        $orderValueUsd = (float) $order->items->sum(fn ($i) => $i->order_qty * $i->unit_price);

        $shipped = DB::table('delivery_challan_items as dci')
            ->join('sales_order_items as soi', 'soi.id', '=', 'dci.sales_order_item_id')
            ->where('soi.sales_order_id', $order->id)
            ->selectRaw('COALESCE(SUM(dci.qty), 0) as qty, COALESCE(SUM(dci.qty * soi.unit_price), 0) as value_usd')
            ->first();

        $materialCost = (float) DB::table('inventory_transactions')
            ->where('sales_order_id', $order->id)
            ->where('type', 'issue')
            ->get(['item_id', 'qty'])
            ->sum(fn ($row) => (float) $row->qty * ($avgRates[$row->item_id] ?? 0.0));

        // Pieces the subcontractor delivered = good qty at the "Subcontract Receipt" stage.
        // If that stage was renamed/removed, fall back to the finished-goods stage so the
        // subcontract bill is still estimated from delivered pieces.
        $subcontractQty = 0;
        if ($order->modality !== 'own' && $order->subcontract_rate !== null) {
            $subcontractQty = (int) $this->goodQtyAtStage($order->id, fn ($q) => $q->where('ps.name', 'Subcontract Receipt'));

            if ($subcontractQty === 0 && ! DB::table('production_stages')->where('name', 'Subcontract Receipt')->exists()) {
                $subcontractQty = (int) $this->goodQtyAtStage($order->id, fn ($q) => $q->where('ps.is_finished_goods', true));
            }
        }
        $subcontractCost = round($subcontractQty * (float) ($order->subcontract_rate ?? 0), 2);

        $usdRate = $order->usd_rate !== null ? (float) $order->usd_rate : null;
        $shippedRevenueUsd = round((float) $shipped->value_usd, 2);
        $shippedRevenueBdt = $usdRate !== null ? round($shippedRevenueUsd * $usdRate, 2) : null;

        $totalCost = round($materialCost + $subcontractCost, 2);
        $grossProfitBdt = $shippedRevenueBdt !== null ? round($shippedRevenueBdt - $totalCost, 2) : null;

        return (object) [
            'order_id' => $order->id,
            'order_no' => $order->order_no,
            'buyer_name' => $order->buyerLabel(),
            'modality' => $order->modality,
            'status' => $order->status,
            'usd_rate' => $usdRate,
            'order_qty' => $order->totalQty(),
            'order_value_usd' => round($orderValueUsd, 2),
            'shipped_qty' => (int) $shipped->qty,
            'shipped_revenue_usd' => $shippedRevenueUsd,
            'shipped_revenue_bdt' => $shippedRevenueBdt,
            'material_cost' => round($materialCost, 2),
            'subcontract_qty' => $subcontractQty,
            'subcontract_cost' => $subcontractCost,
            'total_cost' => $totalCost,
            'gross_profit_bdt' => $grossProfitBdt,
            'margin_pct' => ($grossProfitBdt !== null && $shippedRevenueBdt > 0)
                ? round($grossProfitBdt / $shippedRevenueBdt * 100, 1)
                : null,
        ];
    }
}
