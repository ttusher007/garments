<?php

use App\Exceptions\DuplicateSubmissionException;
use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\PreventsDoubleSubmission;
use App\Livewire\Concerns\RestrictsEntryDate;
use App\Models\ProductionEntry;
use App\Models\ProductionStage;
use App\Models\ProductionUnit;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Services\ProductionEntryService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Daily Production')] class extends Component
{
    use AuthorizesAccess, InteractsWithToasts, PreventsDoubleSubmission, RestrictsEntryDate;

    public string $date = '';

    public ?int $production_unit_id = null;

    public ?int $sales_order_id = null;

    /** @var array<int, array{style_id:?int, sales_order_item_id:?int, production_stage_id:?int, good_qty:string, reject_qty:string, missing_qty:string, cartons:string, remarks:?string}> */
    public array $rows = [];

    public function mount(): void
    {
        $this->authorizePage('production.entry');
        $this->newSubmissionToken();
        $this->date = $this->defaultEntryDate();
        $this->production_unit_id = session('daily_entry.unit_id')
            ?? ProductionUnit::active()->orderBy('type')->orderBy('name')->value('id');
        $this->sales_order_id = session('daily_entry.order_id');
        // Drop a remembered order that no longer belongs to the restored unit.
        if ($this->sales_order_id && ! $this->ordersForSelectedUnit()->contains('id', $this->sales_order_id)) {
            $this->sales_order_id = null;
            session()->forget('daily_entry.order_id');
        }
        $this->loadRows();
    }

    public function updatedDate(): void
    {
        $this->enforceTodayEntryDate('date');
        $this->loadRows();
    }

    public function updatedProductionUnitId(): void
    {
        session(['daily_entry.unit_id' => $this->production_unit_id]);
        // Unit change invalidates the prior order — options are unit-scoped, so clear and reload.
        $this->sales_order_id = null;
        session()->forget('daily_entry.order_id');
        $this->loadRows();
    }

    public function updatedSalesOrderId(): void
    {
        session(['daily_entry.order_id' => $this->sales_order_id]);
        $this->loadRows();
    }

    /** Pull anything already entered for this date + unit + order so re-opening the page is the correction workflow. */
    public function loadRows(): void
    {
        $this->resetValidation();

        if (! $this->production_unit_id || ! $this->date || ! $this->sales_order_id) {
            $this->rows = [$this->emptyRow()];

            return;
        }

        $existing = ProductionEntry::query()
            ->where('production_unit_id', $this->production_unit_id)
            ->whereDate('date', $this->date)
            ->whereHas('item', fn ($q) => $q->where('sales_order_id', $this->sales_order_id))
            ->with('item')
            ->orderBy('id')
            ->get();

        $this->rows = $existing->map(fn ($e) => [
            'style_id' => $e->item?->style_id,
            'sales_order_item_id' => $e->sales_order_item_id,
            'production_stage_id' => $e->production_stage_id,
            'good_qty' => (string) $e->good_qty,
            'reject_qty' => $e->reject_qty > 0 ? (string) $e->reject_qty : '',
            'missing_qty' => $e->missing_qty > 0 ? (string) $e->missing_qty : '',
            'cartons' => $e->cartons !== null ? (string) $e->cartons : '',
            'remarks' => $e->remarks,
        ])->all() ?: [$this->emptyRow()];
    }

    /** Distinct styles on the selected order, in the order their items appear. */
    public function stylesForOrder($orderItems)
    {
        return $orderItems->pluck('style')->unique('id')->values();
    }

    /**
     * Color choices for a row's chosen style. The same style+color can be picked on more than
     * one row as long as each row targets a different process — that dedup happens in
     * stagesForRow(), so this list is not restricted by what other rows already use.
     */
    public function colorsForRow(int $index, ?int $styleId, $orderItems)
    {
        return $orderItems->where('style_id', $styleId)->values();
    }

    /** Color dropdown label for one order item — falls back to the item's own description when it carries no color. */
    public function colorLabel(SalesOrderItem $item): string
    {
        return $item->color?->name ?? 'No color';
    }

    private function emptyRow(): array
    {
        return ['style_id' => null, 'sales_order_item_id' => null, 'production_stage_id' => null, 'good_qty' => '', 'reject_qty' => '', 'missing_qty' => '', 'cartons' => '', 'remarks' => null];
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

    /**
     * Clear whatever depends on a row's changed field: picking a style invalidates its color
     * and process; picking a color (the actual sales_order_item_id) invalidates just the
     * process, since a different color may already use the process another row picked.
     */
    public function updated($property): void
    {
        if (preg_match('/^rows\.(\d+)\.style_id$/', $property, $m)) {
            $this->rows[(int) $m[1]]['sales_order_item_id'] = null;
            $this->rows[(int) $m[1]]['production_stage_id'] = null;
        }

        if (preg_match('/^rows\.(\d+)\.sales_order_item_id$/', $property, $m)) {
            $this->rows[(int) $m[1]]['production_stage_id'] = null;
        }
    }

    public function getTotalsProperty(): array
    {
        $good = 0;
        $reject = 0;
        $missing = 0;
        $cartons = 0;
        foreach ($this->rows as $row) {
            $good += (int) ($row['good_qty'] ?: 0);
            $reject += (int) ($row['reject_qty'] ?: 0);
            $missing += (int) ($row['missing_qty'] ?: 0);
            $cartons += (int) ($row['cartons'] ?: 0);
        }

        return ['good' => $good, 'reject' => $reject, 'missing' => $missing, 'cartons' => $cartons];
    }

    /** Stages applicable to a row's order modality, minus any style+process pair another row already uses (not allowed on one entry). */
    public function stagesForRow(int $index, array $row, $stages, $itemsById)
    {
        $item = $row['sales_order_item_id'] ? ($itemsById[$row['sales_order_item_id']] ?? null) : null;

        $applicable = $item ? $stages->filter(fn ($s) => $s->appliesTo($item->order->modality)) : $stages;

        if (! $item) {
            return $applicable;
        }

        $usedStageIds = collect($this->rows)
            ->except($index)
            ->where('sales_order_item_id', $row['sales_order_item_id'])
            ->pluck('production_stage_id')
            ->filter()
            ->all();

        return $applicable->reject(fn ($s) => in_array($s->id, $usedStageIds));
    }

    /** Whether a row's chosen process is the finished-goods stage (Packing) — only there is Cartons entered. */
    public function isFinishedGoodsStage(array $row, $stages): bool
    {
        return (bool) ($stages->firstWhere('id', $row['production_stage_id'])?->is_finished_goods);
    }

    /**
     * Reference qty shown next to a row's Good input: the previous stage's cumulative total for
     * this item (or the order qty, for the first applicable stage) — see
     * ProductionEntryService::stageQtyHint() for the reasoning.
     */
    public function rowHint(array $row, $itemsById, $stages): ?array
    {
        if (! $row['sales_order_item_id'] || ! $row['production_stage_id']) {
            return null;
        }

        $item = $itemsById[$row['sales_order_item_id']] ?? null;
        $stage = $stages->firstWhere('id', $row['production_stage_id']);

        if (! $item || ! $stage) {
            return null;
        }

        return app(ProductionEntryService::class)->stageQtyHint($item, $stage);
    }

    public function save(ProductionEntryService $service)
    {
        $this->validate([
            'production_unit_id' => ['required', 'integer'],
            'sales_order_id' => ['required', 'integer'],
            ...$this->entryDateRules('date'),
        ]);

        try {
            $saved = $this->withSubmissionGuard('production-entry', fn () => $service->saveDailyEntries(
                $this->date,
                $this->production_unit_id,
                $this->sales_order_id,
                $this->rows,
                auth()->id(),
            ));
        } catch (DuplicateSubmissionException) {
            $this->addError('rows', 'This entry was already submitted.');

            return;
        } catch (RuntimeException $e) {
            $this->addError('rows', $e->getMessage());

            return;
        }

        // Blank the form for the next entry rather than reopening what was just saved —
        // date & unit carry over since the next entry is usually the same shift, but the
        // order and rows reset so a stale selection can't bleed into the next order.
        $this->sales_order_id = null;
        session()->forget('daily_entry.order_id');
        $this->rows = [$this->emptyRow()];
        $this->notify("Production saved — {$saved} row(s) recorded.");
    }

    /**
     * Orders an operator can enter against the selected unit:
     * - assigned to that unit, or
     * - sewing-sub (cutting / other in-house stages run on own units before the sub factory).
     */
    public function ordersForSelectedUnit()
    {
        if (! $this->production_unit_id) {
            return collect();
        }

        $unit = ProductionUnit::query()->find($this->production_unit_id);
        if (! $unit) {
            return collect();
        }

        return SalesOrder::with('buyer')
            ->inProgress()
            ->where(function ($q) use ($unit) {
                $q->where('production_unit_id', $unit->id);
                if ($unit->type === 'own') {
                    $q->orWhere('modality', 'sewing_sub');
                }
            })
            ->orderBy('order_no')
            ->get();
    }

    public function with(): array
    {
        $orders = $this->ordersForSelectedUnit();

        $items = $this->sales_order_id
            ? SalesOrderItem::query()
                ->with(['order', 'style', 'color'])
                ->where('sales_order_id', $this->sales_order_id)
                ->get()
                ->sortBy(fn ($i) => [$i->style->style_no, $i->color?->name])
                ->values()
            : collect();

        return [
            'units' => ProductionUnit::active()->orderBy('type')->orderBy('name')->get(),
            'orders' => $orders,
            'orderItems' => $items,
            'itemsById' => $items->keyBy('id'),
            'stages' => ProductionStage::active()->ordered()->get(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Daily Production</flux:heading>
        <flux:subheading>Pick a date, unit and order, then enter output per style and process. Re-open the same date, unit &amp; order to correct earlier entries.</flux:subheading>
    </div>

    <form wire:submit="save" class="flex flex-col gap-6">
        <flux:card class="flex flex-col gap-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <flux:field>
                    <flux:label>Date</flux:label>
                    <flux:input type="date" wire:model.live="date" :disabled="! $this->canChangeEntryDate" />
                    <flux:error name="date" />
                </flux:field>
                <flux:field>
                    <flux:label>Unit / Factory</flux:label>
                    <flux:select wire:model.live="production_unit_id">
                        @foreach ($units as $u)
                            <flux:select.option value="{{ $u->id }}">{{ $u->name }} ({{ $u->typeLabel() }})</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="production_unit_id" />
                </flux:field>
                <flux:field>
                    <flux:label>Order</flux:label>
                    <flux:select wire:key="order-for-unit-{{ $production_unit_id }}" wire:model.live="sales_order_id">
                        <flux:select.option value="">Select order…</flux:select.option>
                        @foreach ($orders as $order)
                            <flux:select.option value="{{ $order->id }}">{{ $order->order_no }} · {{ $order->buyerLabel() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="sales_order_id" />
                </flux:field>
            </div>
        </flux:card>

        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">Production Rows</flux:heading>

            @if (! $sales_order_id)
                <flux:text class="text-zinc-500">Select an order above to enter production rows.</flux:text>
            @else
            <div wire:loading.class="opacity-50" wire:target="date, production_unit_id, sales_order_id">
                {{-- Mobile: one stacked card per row --}}
                <div class="flex flex-col gap-3 sm:hidden">
                    @foreach ($rows as $i => $row)
                        <div wire:key="mrow-{{ $i }}" class="flex flex-col gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                            <div class="flex items-start justify-between gap-2">
                                <span class="text-xs font-medium text-zinc-500">Row {{ $i + 1 }}</span>
                                <flux:button size="sm" variant="ghost" icon="x-mark" type="button" wire:click="removeRow({{ $i }})" aria-label="Remove row" />
                            </div>

                            <flux:field>
                                <flux:label>Style</flux:label>
                                <flux:select wire:model.live="rows.{{ $i }}.style_id" size="sm">
                                    <flux:select.option value="">Select style…</flux:select.option>
                                    @foreach ($this->stylesForOrder($orderItems) as $style)
                                        <flux:select.option value="{{ $style->id }}">{{ $style->style_no }} {{ $style->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </flux:field>

                            <flux:field>
                                <flux:label>Color</flux:label>
                                <flux:select wire:key="mcolor-{{ $i }}-{{ $row['style_id'] }}" wire:model.live="rows.{{ $i }}.sales_order_item_id" size="sm" :disabled="! $row['style_id']">
                                    <flux:select.option value="">Select color…</flux:select.option>
                                    @foreach ($this->colorsForRow($i, $row['style_id'], $orderItems) as $item)
                                        <flux:select.option value="{{ $item->id }}">{{ $this->colorLabel($item) }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </flux:field>

                            <flux:field>
                                <flux:label>Process</flux:label>
                                <flux:select wire:model.live="rows.{{ $i }}.production_stage_id" size="sm">
                                    <flux:select.option value="">Select process…</flux:select.option>
                                    @foreach ($this->stagesForRow($i, $row, $stages, $itemsById) as $stage)
                                        <flux:select.option value="{{ $stage->id }}">{{ $stage->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </flux:field>

                            @php($hint = $this->rowHint($row, $itemsById, $stages))
                            @if ($hint)
                                <flux:text class="text-xs text-zinc-400">
                                    {{ $hint['label'] }}: {{ number_format($hint['qty']) }} pcs
                                    &middot; {{ $hint['current_label'] }}: {{ number_format($hint['current_qty']) }} pcs
                                </flux:text>
                            @endif

                            <div class="grid grid-cols-3 gap-2">
                                <flux:field>
                                    <flux:label>Good</flux:label>
                                    <flux:input type="number" min="0" size="sm" wire:model="rows.{{ $i }}.good_qty" class="text-right" />
                                </flux:field>
                                <flux:field>
                                    <flux:label>Reject</flux:label>
                                    <flux:input type="number" min="0" size="sm" wire:model="rows.{{ $i }}.reject_qty" class="text-right" />
                                </flux:field>
                                <flux:field>
                                    <flux:label>Missing</flux:label>
                                    <flux:input type="number" min="0" size="sm" wire:model="rows.{{ $i }}.missing_qty" class="text-right" />
                                </flux:field>
                            </div>

                            <flux:field>
                                <flux:label>Cartons</flux:label>
                                <flux:input type="number" min="0" size="sm" wire:model="rows.{{ $i }}.cartons" class="text-right" :disabled="! $this->isFinishedGoodsStage($row, $stages)" placeholder="Packing only" />
                            </flux:field>

                            <flux:field>
                                <flux:label>Remarks</flux:label>
                                <flux:input size="sm" wire:model="rows.{{ $i }}.remarks" />
                            </flux:field>
                        </div>
                    @endforeach

                    <div class="flex items-center justify-between rounded-lg bg-zinc-50 p-3 text-sm font-medium dark:bg-zinc-800">
                        <span>Total (pcs)</span>
                        <span class="flex gap-3 tabular-nums">
                            <span>G {{ number_format($this->totals['good']) }}</span>
                            <span>R {{ number_format($this->totals['reject']) }}</span>
                            <span>M {{ number_format($this->totals['missing']) }}</span>
                            <span>Ctn {{ number_format($this->totals['cartons']) }}</span>
                        </span>
                    </div>
                </div>

                {{-- Tablet/desktop: table --}}
                <div class="hidden overflow-x-auto sm:block">
                    <table class="w-full min-w-[980px] text-sm">
                        <thead>
                            <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                                <th class="py-2 pr-2">Style</th>
                                <th class="py-2 pr-2">Color</th>
                                <th class="py-2 pr-2">Process</th>
                                <th class="py-2 pr-2 text-right">Good</th>
                                <th class="py-2 pr-2 text-right">Reject</th>
                                <th class="py-2 pr-2 text-right">Missing</th>
                                <th class="py-2 pr-2 text-right">Cartons</th>
                                <th class="py-2 pr-2">Remarks</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $i => $row)
                                @php($hint = $this->rowHint($row, $itemsById, $stages))
                                <tr wire:key="row-{{ $i }}" class="border-b border-zinc-100 dark:border-zinc-800">
                                    <td class="py-2 pr-2 min-w-40">
                                        <flux:select wire:model.live="rows.{{ $i }}.style_id" size="sm">
                                            <flux:select.option value="">Select style…</flux:select.option>
                                            @foreach ($this->stylesForOrder($orderItems) as $style)
                                                <flux:select.option value="{{ $style->id }}">{{ $style->style_no }} {{ $style->name }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    </td>
                                    <td class="py-2 pr-2 min-w-32">
                                        <flux:select wire:key="color-{{ $i }}-{{ $row['style_id'] }}" wire:model.live="rows.{{ $i }}.sales_order_item_id" size="sm" :disabled="! $row['style_id']">
                                            <flux:select.option value="">Select color…</flux:select.option>
                                            @foreach ($this->colorsForRow($i, $row['style_id'], $orderItems) as $item)
                                                <flux:select.option value="{{ $item->id }}">{{ $this->colorLabel($item) }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    </td>
                                    <td class="py-2 pr-2 min-w-40">
                                        <flux:select wire:model.live="rows.{{ $i }}.production_stage_id" size="sm">
                                            <flux:select.option value="">Select process…</flux:select.option>
                                            @foreach ($this->stagesForRow($i, $row, $stages, $itemsById) as $stage)
                                                <flux:select.option value="{{ $stage->id }}">{{ $stage->name }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    </td>
                                    <td class="py-2 pr-2 min-w-20">
                                        <flux:input type="number" min="0" size="sm" wire:model="rows.{{ $i }}.good_qty" class="text-right" />
                                        @if ($hint)
                                            <div class="mt-1 text-right text-xs text-zinc-400">
                                                <div>{{ $hint['label'] }}: {{ number_format($hint['qty']) }}</div>
                                                <div>{{ $hint['current_label'] }}: {{ number_format($hint['current_qty']) }}</div>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-2 min-w-20">
                                        <flux:input type="number" min="0" size="sm" wire:model="rows.{{ $i }}.reject_qty" class="text-right" />
                                    </td>
                                    <td class="py-2 pr-2 min-w-20">
                                        <flux:input type="number" min="0" size="sm" wire:model="rows.{{ $i }}.missing_qty" class="text-right" />
                                    </td>
                                    <td class="py-2 pr-2 min-w-24">
                                        <flux:input type="number" min="0" size="sm" wire:model="rows.{{ $i }}.cartons" class="text-right" :disabled="! $this->isFinishedGoodsStage($row, $stages)" placeholder="—" />
                                    </td>
                                    <td class="py-2 pr-2 min-w-36">
                                        <flux:input size="sm" wire:model="rows.{{ $i }}.remarks" />
                                    </td>
                                    <td class="py-2">
                                        <flux:button size="sm" variant="ghost" icon="x-mark" type="button" wire:click="removeRow({{ $i }})" aria-label="Remove row" />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="font-medium">
                                <td colspan="3" class="py-2 pr-2">Total (pcs)</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($this->totals['good']) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($this->totals['reject']) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($this->totals['missing']) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($this->totals['cartons']) }}</td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            @endif

            <flux:error name="rows" />

            @if ($sales_order_id)
                <flux:button type="button" variant="ghost" icon="plus" wire:click="addRow" class="w-full sm:w-auto sm:self-start">Add Row</flux:button>
            @endif
        </flux:card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">Save Production</flux:button>
        </div>
    </form>
</div>
