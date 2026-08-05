<?php

use App\Exceptions\DuplicateSubmissionException;
use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\PreventsDoubleSubmission;
use App\Livewire\Concerns\RestrictsEntryDate;
use App\Models\ProductionEntry;
use App\Models\ProductionStage;
use App\Models\ProductionUnit;
use App\Models\SalesOrderItem;
use App\Services\ProductionEntryService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Daily Production')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, PreventsDoubleSubmission, RestrictsEntryDate;

    public string $date = '';
    public ?int $production_unit_id = null;

    /** @var array<int, array{sales_order_item_id:?int, production_stage_id:?int, good_qty:string, reject_qty:string, missing_qty:string, remarks:?string}> */
    public array $rows = [];

    public function mount(): void
    {
        $this->authorizePage('production.entry');
        $this->newSubmissionToken();
        $this->date = $this->defaultEntryDate();
        $this->production_unit_id = session('daily_entry.unit_id')
            ?? ProductionUnit::active()->orderBy('type')->orderBy('name')->value('id');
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
        $this->loadRows();
    }

    /** Pull anything already entered for this date + unit so re-opening the page is the correction workflow. */
    public function loadRows(): void
    {
        $this->resetValidation();

        if (! $this->production_unit_id || ! $this->date) {
            $this->rows = [$this->emptyRow()];

            return;
        }

        $existing = ProductionEntry::query()
            ->where('production_unit_id', $this->production_unit_id)
            ->whereDate('date', $this->date)
            ->orderBy('id')
            ->get();

        $this->rows = $existing->map(fn ($e) => [
            'sales_order_item_id' => $e->sales_order_item_id,
            'production_stage_id' => $e->production_stage_id,
            'good_qty' => (string) $e->good_qty,
            'reject_qty' => $e->reject_qty > 0 ? (string) $e->reject_qty : '',
            'missing_qty' => $e->missing_qty > 0 ? (string) $e->missing_qty : '',
            'remarks' => $e->remarks,
        ])->all() ?: [$this->emptyRow()];
    }

    private function emptyRow(): array
    {
        return ['sales_order_item_id' => null, 'production_stage_id' => null, 'good_qty' => '', 'reject_qty' => '', 'missing_qty' => '', 'remarks' => null];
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

    public function getTotalsProperty(): array
    {
        $good = 0;
        $reject = 0;
        $missing = 0;
        foreach ($this->rows as $row) {
            $good += (int) ($row['good_qty'] ?: 0);
            $reject += (int) ($row['reject_qty'] ?: 0);
            $missing += (int) ($row['missing_qty'] ?: 0);
        }

        return ['good' => $good, 'reject' => $reject, 'missing' => $missing];
    }

    /** Stages applicable to a row's order modality, in process order. */
    public function stagesForRow(array $row, $stages, $itemsById)
    {
        $item = $row['sales_order_item_id'] ? ($itemsById[$row['sales_order_item_id']] ?? null) : null;

        if (! $item) {
            return $stages;
        }

        return $stages->filter(fn ($s) => $s->appliesTo($item->order->modality));
    }

    public function save(ProductionEntryService $service)
    {
        $this->validate([
            'production_unit_id' => ['required', 'integer'],
            ...$this->entryDateRules('date'),
        ]);

        try {
            $saved = $this->withSubmissionGuard('production-entry', fn () => $service->saveDailyEntries(
                $this->date,
                $this->production_unit_id,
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

        $this->loadRows();
        $this->notify("Production saved — {$saved} row(s) recorded.");
    }

    public function with(): array
    {
        $items = SalesOrderItem::query()
            ->with(['order.buyer', 'style'])
            ->whereHas('order', fn ($q) => $q->inProgress())
            ->get()
            ->sortBy(fn ($i) => [$i->order->order_no, $i->style->style_no])
            ->values();

        return [
            'units' => ProductionUnit::active()->orderBy('type')->orderBy('name')->get(),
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
        <flux:subheading>Enter today's output per order, style and process. Re-open the same date &amp; unit to correct earlier entries.</flux:subheading>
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
            </div>
        </flux:card>

        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">Production Rows</flux:heading>

            <div class="overflow-x-auto" wire:loading.class="opacity-50" wire:target="date, production_unit_id">
                <table class="w-full min-w-[720px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Order / Style</th>
                            <th class="py-2 pr-2">Process</th>
                            <th class="py-2 pr-2 text-right">Good</th>
                            <th class="py-2 pr-2 text-right">Reject</th>
                            <th class="py-2 pr-2 text-right">Missing</th>
                            <th class="py-2 pr-2">Remarks</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $i => $row)
                            <tr wire:key="row-{{ $i }}" class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pr-2 min-w-56">
                                    <flux:select wire:model.live="rows.{{ $i }}.sales_order_item_id" size="sm">
                                        <flux:select.option value="">Select order / style…</flux:select.option>
                                        @foreach ($orderItems as $item)
                                            <flux:select.option value="{{ $item->id }}">{{ $item->order->order_no }} · {{ $item->style->style_no }} {{ $item->description }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </td>
                                <td class="py-2 pr-2 min-w-40">
                                    <flux:select wire:model="rows.{{ $i }}.production_stage_id" size="sm">
                                        <flux:select.option value="">Select process…</flux:select.option>
                                        @foreach ($this->stagesForRow($row, $stages, $itemsById) as $stage)
                                            <flux:select.option value="{{ $stage->id }}">{{ $stage->name }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </td>
                                <td class="py-2 pr-2 min-w-20">
                                    <flux:input type="number" min="0" size="sm" wire:model="rows.{{ $i }}.good_qty" class="text-right" />
                                </td>
                                <td class="py-2 pr-2 min-w-20">
                                    <flux:input type="number" min="0" size="sm" wire:model="rows.{{ $i }}.reject_qty" class="text-right" />
                                </td>
                                <td class="py-2 pr-2 min-w-20">
                                    <flux:input type="number" min="0" size="sm" wire:model="rows.{{ $i }}.missing_qty" class="text-right" />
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
                            <td colspan="2" class="py-2 pr-2">Total (pcs)</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($this->totals['good']) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($this->totals['reject']) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($this->totals['missing']) }}</td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <flux:error name="rows" />

            <flux:button type="button" variant="ghost" icon="plus" wire:click="addRow" class="self-start">Add Row</flux:button>
        </flux:card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">Save Production</flux:button>
        </div>
    </form>
</div>
