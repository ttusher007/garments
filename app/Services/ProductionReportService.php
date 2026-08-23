<?php

namespace App\Services;

use App\Models\ProductionStage;
use App\Models\ProductionUnit;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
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
     * The dashboard's headline "production" figure counts only this stage's good qty, not the
     * sum across all stages — a piece passes through Cutting, Sewing, Finishing, Packing… on its
     * way out, so summing every stage would count the same piece several times over.
     */
    private const DASHBOARD_STAGE = 'Sewing';

    /**
     * Production progress rows, filtered and grouped for the Progress report.
     *
     * Filters: unit_id, from, to, style_id, color_id, stage_id, order_id — all optional.
     * $byDate=true returns one row per (unit, stage, item, date); false collapses dates
     * into a period summary per (unit, stage, item).
     */
    public function progress(array $filters, bool $byDate = true): Collection
    {
        $group = [
            'pu.id', 'pu.name', 'pu.type', 'ps.id', 'ps.name', 'ps.sort_order',
            'soi.id', 'soi.description', 'soi.order_qty', 's.style_no', 's.name', 'c.name', 'so.order_no', 'so.modality',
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
            ->leftJoin('colors as c', 'c.id', '=', 'soi.color_id')
            ->when($filters['unit_id'] ?? null, fn ($q, $v) => $q->where('pe.production_unit_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('pe.date', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('pe.date', '<=', $v))
            ->when($filters['style_id'] ?? null, fn ($q, $v) => $q->where('soi.style_id', $v))
            ->when($filters['color_id'] ?? null, fn ($q, $v) => $q->where('soi.color_id', $v))
            ->when($filters['stage_id'] ?? null, fn ($q, $v) => $q->where('pe.production_stage_id', $v))
            ->when($filters['order_id'] ?? null, fn ($q, $v) => $q->where('so.id', $v))
            ->groupBy($group)
            ->selectRaw('pu.id as unit_id, pu.name as unit_name, pu.type as unit_type,
                ps.id as stage_id, ps.name as stage_name, ps.sort_order,
                soi.id as item_id, soi.description as item_description, soi.order_qty,
                s.style_no, s.name as style_name, c.name as color_name, so.order_no, so.modality,
                '.($byDate ? 'pe.date as date,' : '').'
                SUM(pe.good_qty) as good_qty, SUM(pe.reject_qty) as reject_qty, SUM(pe.missing_qty) as missing_qty,
                SUM(pe.cartons) as cartons')
            ->orderBy('pu.name')
            ->orderBy('ps.sort_order')
            ->when($byDate, fn ($q) => $q->orderBy('pe.date'))
            ->orderBy('so.order_no')
            ->get();
    }

    /**
     * Pivoted progress: one row per order item (order + style + color), one [order_qty, done_qty]
     * pair per process column plus a trailing Shipped column. Process columns are the distinct
     * stages actually recorded against the matched items (in stage sort order) — filters are the
     * same as progress() minus $byDate, which has no meaning for a pivoted view.
     *
     * @return array{stages: Collection, rows: Collection, totals: array}
     */
    public function progressTable(array $filters): array
    {
        $items = SalesOrderItem::query()
            ->with(['style', 'color', 'order'])
            ->whereHas('order', function ($q) use ($filters) {
                $q->when($filters['unit_id'] ?? null, fn ($q, $v) => $q->where('production_unit_id', $v))
                    ->when($filters['order_id'] ?? null, fn ($q, $v) => $q->where('id', $v));
            })
            ->when($filters['style_id'] ?? null, fn ($q, $v) => $q->where('style_id', $v))
            ->when($filters['color_id'] ?? null, fn ($q, $v) => $q->where('color_id', $v))
            ->get();

        if ($items->isEmpty()) {
            return ['stages' => collect(), 'rows' => collect(), 'totals' => []];
        }

        $itemIds = $items->pluck('id');

        $entrySums = DB::table('production_entries as pe')
            ->join('production_stages as ps', 'ps.id', '=', 'pe.production_stage_id')
            ->whereIn('pe.sales_order_item_id', $itemIds)
            ->when($filters['unit_id'] ?? null, fn ($q, $v) => $q->where('pe.production_unit_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('pe.date', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('pe.date', '<=', $v))
            ->when($filters['stage_id'] ?? null, fn ($q, $v) => $q->where('pe.production_stage_id', $v))
            ->groupBy('pe.sales_order_item_id', 'ps.id', 'ps.name', 'ps.sort_order', 'ps.is_finished_goods')
            ->selectRaw('pe.sales_order_item_id as item_id, ps.id as stage_id, ps.name as stage_name, ps.sort_order, ps.is_finished_goods,
                SUM(pe.good_qty) as good_qty, SUM(pe.cartons) as cartons')
            ->orderBy('ps.sort_order')
            ->get();

        $stages = $entrySums->unique('stage_id')->sortBy('sort_order')->values()
            ->map(fn ($s) => ['id' => $s->stage_id, 'name' => $s->stage_name, 'is_finished_goods' => (bool) $s->is_finished_goods])
            ->values();

        $sumsByItem = $entrySums->groupBy('item_id');

        $shippedByItem = DB::table('delivery_challan_items as dci')
            ->whereIn('dci.sales_order_item_id', $itemIds)
            ->groupBy('dci.sales_order_item_id')
            ->selectRaw('dci.sales_order_item_id as item_id, SUM(dci.qty) as shipped_qty')
            ->pluck('shipped_qty', 'item_id');

        $rows = $items
            ->sortBy(fn ($i) => [$i->order->order_no, $i->style->style_no, $i->color?->name])
            ->values()
            ->map(function ($item) use ($stages, $sumsByItem, $shippedByItem) {
                $byStage = ($sumsByItem[$item->id] ?? collect())->keyBy('stage_id');

                $cells = $stages->map(fn ($stage) => [
                    'order_qty' => (int) $item->order_qty,
                    'done_qty' => (int) ($byStage[$stage['id']]->good_qty ?? 0),
                    'cartons' => (int) ($byStage[$stage['id']]->cartons ?? 0),
                ])->values();

                return [
                    'order_no' => $item->order->order_no,
                    'style_no' => $item->style->style_no,
                    'style_name' => $item->style->name,
                    'color_name' => $item->color?->name ?? '—',
                    'order_qty' => (int) $item->order_qty,
                    'cells' => $cells,
                    'shipped_qty' => (int) ($shippedByItem[$item->id] ?? 0),
                ];
            });

        $totals = [
            'order_qty' => $rows->sum('order_qty'),
            'cells' => $stages->map(fn ($stage, $i) => [
                'order_qty' => $rows->sum('order_qty'),
                'done_qty' => $rows->sum(fn ($r) => $r['cells'][$i]['done_qty']),
                'cartons' => $rows->sum(fn ($r) => $r['cells'][$i]['cartons']),
            ])->values(),
            'shipped_qty' => $rows->sum('shipped_qty'),
        ];

        return ['stages' => $stages, 'rows' => $rows, 'totals' => $totals];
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
        $order = SalesOrder::with(['buyer', 'items.style', 'items.color', 'productionUnit'])->findOrFail($salesOrderId);

        $stages = ProductionStage::query()
            ->active()
            ->forModality($order->modality)
            ->ordered()
            ->get();

        $sums = DB::table('production_entries')
            ->whereIn('sales_order_item_id', $order->items->pluck('id'))
            ->groupBy('sales_order_item_id', 'production_stage_id')
            ->selectRaw('sales_order_item_id, production_stage_id,
                SUM(good_qty) as good, SUM(reject_qty) as reject, SUM(missing_qty) as missing, SUM(cartons) as cartons')
            ->get()
            ->groupBy('sales_order_item_id');

        $items = $order->items->map(function ($item) use ($stages, $sums) {
            $byStage = ($sums[$item->id] ?? collect())->keyBy('production_stage_id');

            $rows = $stages->values()->map(fn ($stage) => [
                'stage_id' => $stage->id,
                'stage_name' => $stage->name,
                'is_finished_goods' => (bool) $stage->is_finished_goods,
                'good' => (int) ($byStage[$stage->id]->good ?? 0),
                'reject' => (int) ($byStage[$stage->id]->reject ?? 0),
                'missing' => (int) ($byStage[$stage->id]->missing ?? 0),
                'cartons' => (int) ($byStage[$stage->id]->cartons ?? 0),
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
     * Dashboard: per-unit totals for one day, broken down by process (stage). The unit-level
     * totals count only the DASHBOARD_STAGE (a piece is otherwise counted once per stage it
     * passes through); the per-stage breakdown itself still lists every stage. Idle units still
     * appear (with an empty stage list) so the widget reflects every active unit.
     *
     * @return Collection<int, array{unit: ProductionUnit, stages: Collection, good_qty: int, reject_qty: int, missing_qty: int}>
     */
    public function dailyByUnitAndStage(string $date): Collection
    {
        $stageSums = DB::table('production_entries as pe')
            ->join('production_stages as ps', 'ps.id', '=', 'pe.production_stage_id')
            ->whereDate('pe.date', $date)
            ->groupBy('pe.production_unit_id', 'ps.id', 'ps.name', 'ps.sort_order')
            ->selectRaw('pe.production_unit_id, ps.id as stage_id, ps.name as stage_name,
                SUM(pe.good_qty) as good_qty, SUM(pe.reject_qty) as reject_qty, SUM(pe.missing_qty) as missing_qty')
            ->orderBy('ps.sort_order')
            ->get()
            ->groupBy('production_unit_id');

        return ProductionUnit::active()->orderBy('type')->orderBy('name')->get()
            ->map(function (ProductionUnit $unit) use ($stageSums) {
                $stages = $stageSums[$unit->id] ?? collect();
                $headline = $stages->firstWhere('stage_name', self::DASHBOARD_STAGE);

                return [
                    'unit' => $unit,
                    'stages' => $stages->values(),
                    'good_qty' => (int) ($headline->good_qty ?? 0),
                    'reject_qty' => (int) ($headline->reject_qty ?? 0),
                    'missing_qty' => (int) ($headline->missing_qty ?? 0),
                ];
            });
    }

    /**
     * Dashboard: units × days matrix of good qty for a month ('YYYY-MM'). Cells count only the
     * DASHBOARD_STAGE, same as dailyByUnitAndStage — see that method's note on why. Each row also
     * carries that unit's process-wise sum for the month, for the expandable breakdown under it.
     *
     * @return array{days: list<int>, rows: array<int, array{unit: object, cells: array<int, int>, total: int, stages: Collection}>}
     */
    public function monthMatrix(string $yearMonth): array
    {
        $start = Carbon::parse($yearMonth.'-01');
        $end = $start->copy()->endOfMonth();
        $days = range(1, $end->day);

        $sums = DB::table('production_entries as pe')
            ->join('production_stages as ps', 'ps.id', '=', 'pe.production_stage_id')
            ->where('ps.name', self::DASHBOARD_STAGE)
            ->whereDate('pe.date', '>=', $start->toDateString())
            ->whereDate('pe.date', '<=', $end->toDateString())
            ->groupBy('pe.production_unit_id', 'pe.date')
            ->selectRaw('pe.production_unit_id, pe.date, SUM(pe.good_qty) as good_qty')
            ->get();

        $byUnit = $sums->groupBy('production_unit_id');

        $stageSums = DB::table('production_entries as pe')
            ->join('production_stages as ps', 'ps.id', '=', 'pe.production_stage_id')
            ->whereDate('pe.date', '>=', $start->toDateString())
            ->whereDate('pe.date', '<=', $end->toDateString())
            ->groupBy('pe.production_unit_id', 'ps.id', 'ps.name', 'ps.sort_order')
            ->selectRaw('pe.production_unit_id, ps.id as stage_id, ps.name as stage_name,
                SUM(pe.good_qty) as good_qty, SUM(pe.reject_qty) as reject_qty, SUM(pe.missing_qty) as missing_qty')
            ->orderBy('ps.sort_order')
            ->get()
            ->groupBy('production_unit_id');

        $rows = ProductionUnit::active()->orderBy('type')->orderBy('name')->get()
            ->map(function (ProductionUnit $unit) use ($byUnit, $days, $stageSums) {
                $cells = array_fill_keys($days, 0);
                foreach ($byUnit[$unit->id] ?? [] as $sum) {
                    $cells[Carbon::parse($sum->date)->day] = (int) $sum->good_qty;
                }

                return [
                    'unit' => $unit,
                    'cells' => $cells,
                    'total' => array_sum($cells),
                    'stages' => ($stageSums[$unit->id] ?? collect())->values(),
                ];
            })
            ->all();

        return ['days' => $days, 'rows' => $rows];
    }
}
