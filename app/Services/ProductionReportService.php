<?php

namespace App\Services;

use App\Models\ProductionStage;
use App\Models\ProductionUnit;
use App\Models\SalesOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-side queries for the production module: progress report, order WIP and the
 * dashboard's daily/monthly figures. All quantities are pieces (integers).
 */
class ProductionReportService
{
    /**
     * Production progress rows, filtered and grouped for the Progress report.
     *
     * Filters: unit_id, from, to, style_id, stage_id, order_id — all optional.
     * $byDate=true returns one row per (unit, stage, item, date); false collapses dates
     * into a period summary per (unit, stage, item).
     */
    public function progress(array $filters, bool $byDate = true): Collection
    {
        $group = [
            'pu.id', 'pu.name', 'pu.type', 'ps.id', 'ps.name', 'ps.sort_order',
            'soi.id', 'soi.description', 'soi.order_qty', 's.style_no', 's.name', 'so.order_no', 'so.modality',
        ];
        if ($byDate) {
            $group[] = 'pe.date';
        }

        return DB::table('production_entries as pe')
            ->join('production_units as pu', 'pu.id', '=', 'pe.production_unit_id')
            ->join('production_stages as ps', 'ps.id', '=', 'pe.production_stage_id')
            ->join('sales_order_items as soi', 'soi.id', '=', 'pe.sales_order_item_id')
            ->join('sales_orders as so', 'so.id', '=', 'soi.sales_order_id')
            ->join('styles as s', 's.id', '=', 'soi.style_id')
            ->when($filters['unit_id'] ?? null, fn ($q, $v) => $q->where('pe.production_unit_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('pe.date', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('pe.date', '<=', $v))
            ->when($filters['style_id'] ?? null, fn ($q, $v) => $q->where('soi.style_id', $v))
            ->when($filters['stage_id'] ?? null, fn ($q, $v) => $q->where('pe.production_stage_id', $v))
            ->when($filters['order_id'] ?? null, fn ($q, $v) => $q->where('so.id', $v))
            ->groupBy($group)
            ->selectRaw('pu.id as unit_id, pu.name as unit_name, pu.type as unit_type,
                ps.id as stage_id, ps.name as stage_name, ps.sort_order,
                soi.id as item_id, soi.description as item_description, soi.order_qty,
                s.style_no, s.name as style_name, so.order_no, so.modality,
                '.($byDate ? 'pe.date as date,' : '').'
                SUM(pe.good_qty) as good_qty, SUM(pe.reject_qty) as reject_qty, SUM(pe.missing_qty) as missing_qty')
            ->orderBy('pu.name')
            ->orderBy('ps.sort_order')
            ->when($byDate, fn ($q) => $q->orderBy('pe.date'))
            ->orderBy('so.order_no')
            ->get();
    }

    /**
     * Stage-by-stage WIP for one order. Per item: cumulative good/reject/missing per applicable
     * stage (in sort order), WIP held in each stage = cum good here − cum good at the next
     * stage, and balance vs order qty.
     *
     * @return array{order: SalesOrder, items: array}
     */
    public function wipByOrder(int $salesOrderId): array
    {
        $order = SalesOrder::with(['buyer', 'items.style', 'productionUnit'])->findOrFail($salesOrderId);

        $stages = ProductionStage::query()
            ->active()
            ->forModality($order->modality)
            ->ordered()
            ->get();

        $sums = DB::table('production_entries')
            ->whereIn('sales_order_item_id', $order->items->pluck('id'))
            ->groupBy('sales_order_item_id', 'production_stage_id')
            ->selectRaw('sales_order_item_id, production_stage_id,
                SUM(good_qty) as good, SUM(reject_qty) as reject, SUM(missing_qty) as missing')
            ->get()
            ->groupBy('sales_order_item_id');

        $items = $order->items->map(function ($item) use ($stages, $sums) {
            $byStage = ($sums[$item->id] ?? collect())->keyBy('production_stage_id');

            $rows = $stages->values()->map(fn ($stage) => [
                'stage_id' => $stage->id,
                'stage_name' => $stage->name,
                'good' => (int) ($byStage[$stage->id]->good ?? 0),
                'reject' => (int) ($byStage[$stage->id]->reject ?? 0),
                'missing' => (int) ($byStage[$stage->id]->missing ?? 0),
            ])->all();

            foreach ($rows as $i => &$row) {
                $nextGood = $rows[$i + 1]['good'] ?? 0;
                $row['wip'] = $row['good'] - $nextGood;                 // pieces sitting in this stage
                $row['balance'] = $item->order_qty - $row['good'];      // pieces yet to pass this stage
            }
            unset($row);

            return [
                'item' => $item,
                'stages' => $rows,
            ];
        })->all();

        return ['order' => $order, 'items' => $items];
    }

    /**
     * Dashboard: per-unit totals for one day. Left join keeps idle units visible with zeros.
     */
    public function dailyByUnit(string $date): Collection
    {
        return DB::table('production_units as pu')
            ->leftJoin('production_entries as pe', function ($join) use ($date) {
                $join->on('pe.production_unit_id', '=', 'pu.id')
                    ->whereDate('pe.date', $date);
            })
            ->where('pu.is_active', true)
            ->groupBy('pu.id', 'pu.name', 'pu.type')
            ->selectRaw('pu.id, pu.name, pu.type,
                COALESCE(SUM(pe.good_qty), 0) as good_qty,
                COALESCE(SUM(pe.reject_qty), 0) as reject_qty,
                COALESCE(SUM(pe.missing_qty), 0) as missing_qty')
            ->orderBy('pu.type')
            ->orderBy('pu.name')
            ->get();
    }

    /**
     * Dashboard: units × days matrix of good qty for a month ('YYYY-MM').
     *
     * @return array{days: list<int>, rows: array<int, array{unit: object, cells: array<int, int>, total: int}>}
     */
    public function monthMatrix(string $yearMonth): array
    {
        $start = Carbon::parse($yearMonth.'-01');
        $end = $start->copy()->endOfMonth();
        $days = range(1, $end->day);

        $sums = DB::table('production_entries')
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->groupBy('production_unit_id', 'date')
            ->selectRaw('production_unit_id, date, SUM(good_qty) as good_qty')
            ->get();

        $byUnit = $sums->groupBy('production_unit_id');

        $rows = ProductionUnit::active()->orderBy('type')->orderBy('name')->get()
            ->map(function (ProductionUnit $unit) use ($byUnit, $days) {
                $cells = array_fill_keys($days, 0);
                foreach ($byUnit[$unit->id] ?? [] as $sum) {
                    $cells[Carbon::parse($sum->date)->day] = (int) $sum->good_qty;
                }

                return [
                    'unit' => $unit,
                    'cells' => $cells,
                    'total' => array_sum($cells),
                ];
            })
            ->all();

        return ['days' => $days, 'rows' => $rows];
    }
}
