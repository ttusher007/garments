<?php

namespace App\Services;

use App\Models\ProductionEntry;
use App\Models\ProductionStage;
use App\Models\SalesOrderItem;
use RuntimeException;

/**
 * Persists the Daily Production entry grid. Each row targets the unique grain
 * (date, unit, order item, stage): existing rows are updated, all-zero rows are removed,
 * so re-opening the same day+unit+order and re-saving is the correction workflow.
 */
class ProductionEntryService
{
    /**
     * @param  array<int, array{sales_order_item_id:?int, production_stage_id:?int, good_qty:mixed, reject_qty:mixed, missing_qty:mixed, remarks:?string}>  $rows
     * @return int number of rows saved (created or updated)
     */
    public function saveDailyEntries(string $date, int $unitId, int $salesOrderId, array $rows, int $userId): int
    {
        $rows = $this->normalize($rows);
        $this->validate($rows, $date, $unitId);

        $saved = 0;
        $keptIds = [];

        foreach ($rows as $row) {
            // whereDate for the lookup — the date column may carry a time component on some
            // drivers (e.g. SQLite), which a plain equality on 'Y-m-d' would miss.
            $grainQuery = ProductionEntry::whereDate('date', $date)
                ->where('production_unit_id', $unitId)
                ->where('sales_order_item_id', $row['sales_order_item_id'])
                ->where('production_stage_id', $row['production_stage_id']);

            $isEmpty = $row['good_qty'] === 0 && $row['reject_qty'] === 0 && $row['missing_qty'] === 0;

            if ($isEmpty) {
                // An all-zero row deletes any previously saved entry for the grain.
                $grainQuery->delete();

                continue;
            }

            $entry = $grainQuery->first() ?? new ProductionEntry([
                'date' => $date,
                'production_unit_id' => $unitId,
                'sales_order_item_id' => $row['sales_order_item_id'],
                'production_stage_id' => $row['production_stage_id'],
            ]);
            $entry->fill([
                'good_qty' => $row['good_qty'],
                'reject_qty' => $row['reject_qty'],
                'missing_qty' => $row['missing_qty'],
                'cartons' => $row['cartons'],
                'remarks' => $row['remarks'] ?: null,
                'updated_by' => $userId,
            ]);
            if (! $entry->exists) {
                $entry->created_by = $userId;
            }
            $entry->save();
            $keptIds[] = $entry->id;
            $saved++;
        }

        // The grid shows everything recorded for this date + unit + order, so rows the operator
        // removed from it are deletions — scoped to this order so other orders' entries for the
        // same date + unit are left untouched.
        ProductionEntry::whereDate('date', $date)
            ->where('production_unit_id', $unitId)
            ->whereHas('item', fn ($q) => $q->where('sales_order_id', $salesOrderId))
            ->whereNotIn('id', $keptIds)
            ->delete();

        return $saved;
    }

    /**
     * The reference qty shown next to a row's Good input: the previous stage's all-time
     * cumulative for this item, or the order qty when this is the first applicable stage
     * (Cutting typically has none — it's compared to the order qty instead, and is allowed to
     * exceed it since cut qty routinely runs a few % over to cover shipment-matching losses).
     * Also carries this stage's own all-time cumulative already entered, so the operator can see
     * how much of it is already recorded before adding today's figure on top.
     *
     * @return array{label: string, qty: int, current_label: string, current_qty: int}
     */
    public function stageQtyHint(SalesOrderItem $item, ProductionStage $stage): array
    {
        $stages = ProductionStage::active()->forModality($item->order->modality)->ordered()->get();
        $index = $stages->search(fn ($s) => $s->id === $stage->id);

        $currentQty = (int) ProductionEntry::where('sales_order_item_id', $item->id)
            ->where('production_stage_id', $stage->id)
            ->sum('good_qty');
        $currentLabel = $stage->name.' Total So Far';

        if ($index === false || $index === 0) {
            return ['label' => 'Order Qty', 'qty' => (int) $item->order_qty, 'current_label' => $currentLabel, 'current_qty' => $currentQty];
        }

        $previousStage = $stages[$index - 1];
        $qty = (int) ProductionEntry::where('sales_order_item_id', $item->id)
            ->where('production_stage_id', $previousStage->id)
            ->sum('good_qty');

        return ['label' => $previousStage->name.' Total', 'qty' => $qty, 'current_label' => $currentLabel, 'current_qty' => $currentQty];
    }

    /** @return array<int, array<string, mixed>> rows with ints cast, blank rows dropped */
    private function normalize(array $rows): array
    {
        return collect($rows)
            ->map(fn ($row) => [
                'sales_order_item_id' => $row['sales_order_item_id'] ? (int) $row['sales_order_item_id'] : null,
                'production_stage_id' => $row['production_stage_id'] ? (int) $row['production_stage_id'] : null,
                'good_qty' => max(0, (int) ($row['good_qty'] ?: 0)),
                'reject_qty' => max(0, (int) ($row['reject_qty'] ?: 0)),
                'missing_qty' => max(0, (int) ($row['missing_qty'] ?: 0)),
                'cartons' => ! empty($row['cartons']) ? max(0, (int) $row['cartons']) : null,
                'remarks' => $row['remarks'] ?? null,
            ])
            // A fully untouched row (no item, no stage, no qty) is just grid noise — drop it.
            ->reject(fn ($row) => $row['sales_order_item_id'] === null && $row['production_stage_id'] === null
                && $row['good_qty'] === 0 && $row['reject_qty'] === 0 && $row['missing_qty'] === 0)
            ->values()
            ->all();
    }

    private function validate(array $rows, string $date, int $unitId): void
    {
        if ($rows === []) {
            throw new RuntimeException('Nothing to save — add at least one production row.');
        }

        $seen = [];

        foreach ($rows as $i => $row) {
            $line = $i + 1;

            if (! $row['sales_order_item_id'] || ! $row['production_stage_id']) {
                throw new RuntimeException("Row {$line}: select both an order/style and a process.");
            }

            $key = $row['sales_order_item_id'].':'.$row['production_stage_id'];
            if (isset($seen[$key])) {
                throw new RuntimeException("Row {$line} repeats the same order/style and process as row {$seen[$key]}. Combine them into one row.");
            }
            $seen[$key] = $line;

            $item = SalesOrderItem::with('order')->find($row['sales_order_item_id']);
            if (! $item) {
                throw new RuntimeException("Row {$line}: the selected order item no longer exists.");
            }

            $stage = ProductionStage::find($row['production_stage_id']);
            if (! $stage || ! $stage->appliesTo($item->order->modality)) {
                throw new RuntimeException("Row {$line}: the selected process does not apply to a {$item->order->modalityLabel()} order.");
            }

            $this->enforceStageHierarchy($row, $item, $stage, $date, $unitId, $line);
        }
    }

    /**
     * A stage's all-time cumulative good qty for an item must not exceed the previous stage's
     * (in the modality's stage sort order) — e.g. Sewing can't outrun Cutting. The very first
     * applicable stage (typically Cutting) has no previous stage, so it is exempt: cut qty is
     * routinely a few % above order qty to cover shipment-matching losses downstream.
     */
    private function enforceStageHierarchy(array $row, SalesOrderItem $item, ProductionStage $stage, string $date, int $unitId, int $line): void
    {
        $stages = ProductionStage::active()->forModality($item->order->modality)->ordered()->get();
        $index = $stages->search(fn ($s) => $s->id === $stage->id);

        if ($index === false || $index === 0) {
            return;
        }

        $previousStage = $stages[$index - 1];

        $previousTotal = (int) ProductionEntry::where('sales_order_item_id', $item->id)
            ->where('production_stage_id', $previousStage->id)
            ->sum('good_qty');

        $existingGoodQty = (int) (ProductionEntry::whereDate('date', $date)
            ->where('production_unit_id', $unitId)
            ->where('sales_order_item_id', $item->id)
            ->where('production_stage_id', $stage->id)
            ->value('good_qty') ?? 0);

        $currentTotal = (int) ProductionEntry::where('sales_order_item_id', $item->id)
            ->where('production_stage_id', $stage->id)
            ->sum('good_qty');

        $projectedTotal = $currentTotal - $existingGoodQty + $row['good_qty'];

        if ($projectedTotal > $previousTotal) {
            throw new RuntimeException("Row {$line}: {$stage->name} total ({$projectedTotal}) cannot exceed {$previousStage->name} total ({$previousTotal}) for this style/color.");
        }
    }
}
