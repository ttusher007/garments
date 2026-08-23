<?php

use App\Exports\ProductionProgressTableExport;
use App\Livewire\Concerns\AuthorizesAccess;
use App\Models\Color;
use App\Models\ProductionStage;
use App\Models\ProductionUnit;
use App\Models\SalesOrder;
use App\Models\Style;
use App\Services\ProductionReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Livewire\Attributes\Title;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

new #[Title('Production Progress')] class extends Component
{
    use AuthorizesAccess;

    public ?int $unit_id = null;

    public string $from = '';

    public string $to = '';

    public ?int $style_id = null;

    public ?int $color_id = null;

    public ?int $stage_id = null;

    public ?int $order_id = null;

    public bool $byDate = true;

    public string $view = 'list';

    public function mount(): void
    {
        $this->authorizePage('production.reports');
        $this->from = now()->toDateString();
        $this->to = now()->toDateString();
    }

    /** Current filter set shared by the list query, the tabular query and both exports. */
    public function filters(): array
    {
        return [
            'unit_id' => $this->unit_id,
            'from' => $this->from ?: null,
            'to' => $this->to ?: null,
            'style_id' => $this->style_id,
            'color_id' => $this->color_id,
            'stage_id' => $this->stage_id,
            'order_id' => $this->order_id,
        ];
    }

    public function exportTablePdf(ProductionReportService $service)
    {
        $data = $service->progressTable($this->filters());
        $pdf = Pdf::loadView('pages.reports.production-progress-table-pdf', $data);

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'production-progress-'.now()->format('Ymd-His').'.pdf',
        );
    }

    public function exportTableExcel(ProductionReportService $service)
    {
        $data = $service->progressTable($this->filters());

        return Excel::download(new ProductionProgressTableExport($data), 'production-progress-'.now()->format('Ymd-His').'.xlsx');
    }

    public function with(ProductionReportService $service): array
    {
        $filters = $this->filters();

        $result = [
            'units' => ProductionUnit::orderBy('type')->orderBy('name')->get(['id', 'name', 'type']),
            'styles' => Style::orderBy('style_no')->get(['id', 'style_no', 'name']),
            'colors' => Color::active()->orderBy('name')->get(['id', 'name']),
            'stages' => ProductionStage::ordered()->get(['id', 'name']),
            'orders' => SalesOrder::orderBy('order_no')->get(['id', 'order_no']),
        ];

        if ($this->view === 'table') {
            $table = $service->progressTable($filters);

            return $result + [
                'tableStages' => $table['stages'],
                'tableRows' => $table['rows'],
                'tableTotals' => $table['totals'],
            ];
        }

        $rows = $service->progress($filters, $this->byDate);

        return $result + [
            'rowsByUnit' => $rows->groupBy('unit_id'),
            'totals' => [
                'good' => (int) $rows->sum('good_qty'),
                'reject' => (int) $rows->sum('reject_qty'),
                'missing' => (int) $rows->sum('missing_qty'),
            ],
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">Production Progress</flux:heading>

    <flux:card class="flex flex-col gap-4">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-7">
            <flux:field>
                <flux:label>Unit / Factory</flux:label>
                <flux:select wire:model.live="unit_id">
                    <flux:select.option value="">All units</flux:select.option>
                    @foreach ($units as $u)
                        <flux:select.option value="{{ $u->id }}">{{ $u->name }}</flux:select.option>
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
            <flux:field>
                <flux:label>Style</flux:label>
                <flux:select wire:model.live="style_id">
                    <flux:select.option value="">All styles</flux:select.option>
                    @foreach ($styles as $s)
                        <flux:select.option value="{{ $s->id }}">{{ $s->style_no }} — {{ $s->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </flux:field>
            <flux:field>
                <flux:label>Color</flux:label>
                <flux:select wire:model.live="color_id">
                    <flux:select.option value="">All colors</flux:select.option>
                    @foreach ($colors as $c)
                        <flux:select.option value="{{ $c->id }}">{{ $c->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </flux:field>
            <flux:field>
                <flux:label>Process</flux:label>
                <flux:select wire:model.live="stage_id">
                    <flux:select.option value="">All processes</flux:select.option>
                    @foreach ($stages as $st)
                        <flux:select.option value="{{ $st->id }}">{{ $st->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </flux:field>
            <flux:field>
                <flux:label>Order</flux:label>
                <flux:select wire:model.live="order_id">
                    <flux:select.option value="">All orders</flux:select.option>
                    @foreach ($orders as $o)
                        <flux:select.option value="{{ $o->id }}">{{ $o->order_no }}</flux:select.option>
                    @endforeach
                </flux:select>
            </flux:field>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:radio.group wire:model.live="view" variant="segmented">
                <flux:radio value="list" label="List" />
                <flux:radio value="table" label="Tabular" />
            </flux:radio.group>

            @if ($view === 'list')
                <flux:switch wire:model.live="byDate" label="Show date-wise rows" />
            @else
                <div class="flex gap-2">
                    <flux:button size="sm" variant="ghost" icon="arrow-down-tray" wire:click="exportTablePdf">PDF</flux:button>
                    <flux:button size="sm" variant="ghost" icon="arrow-down-tray" wire:click="exportTableExcel">Excel</flux:button>
                </div>
            @endif
        </div>
    </flux:card>

    @if ($view === 'table')
        <flux:card class="flex flex-col gap-3">
            @if ($tableRows->isEmpty())
                <flux:text class="text-center text-zinc-500">No matching order items for the selected filters.</flux:text>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm" style="min-width: {{ 620 + $tableStages->count() * 140 }}px">
                        <thead>
                            <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                                <th class="py-2 pr-2" rowspan="2">SL#</th>
                                <th class="py-2 pr-2" rowspan="2">Order #</th>
                                <th class="py-2 pr-2" rowspan="2">Style</th>
                                <th class="py-2 pr-2" rowspan="2">Color</th>
                                <th class="py-2 pr-2 text-right" rowspan="2">Order Qty</th>
                                @foreach ($tableStages as $stage)
                                    <th class="py-2 pr-2 text-center border-l border-zinc-200 dark:border-zinc-700" colspan="2">{{ $stage['name'] }}</th>
                                @endforeach
                                <th class="py-2 pr-2 text-right border-l border-zinc-200 dark:border-zinc-700" rowspan="2">Shipped</th>
                            </tr>
                            <tr class="border-b border-zinc-200 text-right text-xs text-zinc-400 dark:border-zinc-700">
                                @foreach ($tableStages as $stage)
                                    <th class="py-1 pr-2 border-l border-zinc-200 dark:border-zinc-700">Ord.</th>
                                    <th class="py-1 pr-2">Done</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tableRows as $i => $row)
                                <tr class="border-b border-zinc-100 dark:border-zinc-800">
                                    <td class="py-2 pr-2">{{ $i + 1 }}</td>
                                    <td class="py-2 pr-2">{{ $row['order_no'] }}</td>
                                    <td class="py-2 pr-2">{{ $row['style_no'] }} — {{ $row['style_name'] }}</td>
                                    <td class="py-2 pr-2">{{ $row['color_name'] }}</td>
                                    <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row['order_qty']) }}</td>
                                    @foreach ($row['cells'] as $j => $cell)
                                        <td class="py-2 pr-2 text-right tabular-nums border-l border-zinc-100 dark:border-zinc-800">{{ number_format($cell['order_qty']) }}</td>
                                        <td class="py-2 pr-2 text-right tabular-nums {{ $cell['done_qty'] < $cell['order_qty'] ? 'text-amber-600' : 'text-emerald-600' }}">
                                            {{ number_format($cell['done_qty']) }}
                                            @if ($tableStages[$j]['is_finished_goods'])
                                                <div class="text-xs font-normal text-zinc-400">{{ number_format($cell['cartons']) }} ctn</div>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="py-2 pr-2 text-right tabular-nums border-l border-zinc-100 dark:border-zinc-800">{{ number_format($row['shipped_qty']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="font-medium">
                                <td class="py-2 pr-2" colspan="4">Total</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($tableTotals['order_qty']) }}</td>
                                @foreach ($tableTotals['cells'] as $j => $cell)
                                    <td class="py-2 pr-2 text-right tabular-nums border-l border-zinc-100 dark:border-zinc-800">{{ number_format($cell['order_qty']) }}</td>
                                    <td class="py-2 pr-2 text-right tabular-nums">
                                        {{ number_format($cell['done_qty']) }}
                                        @if ($tableStages[$j]['is_finished_goods'])
                                            <div class="text-xs font-normal text-zinc-400">{{ number_format($cell['cartons']) }} ctn</div>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="py-2 pr-2 text-right tabular-nums border-l border-zinc-100 dark:border-zinc-800">{{ number_format($tableTotals['shipped_qty']) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </flux:card>
    @endif

    @if ($view === 'list')
    @forelse ($rowsByUnit as $unitRows)
        <flux:card class="flex flex-col gap-3">
            <div class="flex items-center gap-2">
                <flux:heading size="sm">{{ $unitRows->first()->unit_name }}</flux:heading>
                <flux:badge :color="$unitRows->first()->unit_type === 'own' ? 'blue' : 'amber'" size="sm">
                    {{ $unitRows->first()->unit_type === 'own' ? 'Own' : 'Subcontract' }}
                </flux:badge>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Process</th>
                            <th class="py-2 pr-2">Order</th>
                            <th class="py-2 pr-2">Style / Item</th>
                            <th class="py-2 pr-2">Color</th>
                            @if ($byDate)
                                <th class="py-2 pr-2">Date</th>
                            @endif
                            <th class="py-2 pr-2 text-right">Good (pcs)</th>
                            <th class="py-2 pr-2 text-right">Reject</th>
                            <th class="py-2 pr-2 text-right">Missing</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($unitRows as $row)
                            <tr class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pr-2 font-medium text-zinc-800 dark:text-white">{{ $row->stage_name }}</td>
                                <td class="py-2 pr-2">{{ $row->order_no }}</td>
                                <td class="py-2 pr-2">{{ $row->style_no }} — {{ $row->item_description }}</td>
                                <td class="py-2 pr-2">{{ $row->color_name ?? '—' }}</td>
                                @if ($byDate)
                                    <td class="py-2 pr-2 whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($row->date)->format('d-M-Y') }}</td>
                                @endif
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->good_qty) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums {{ $row->reject_qty > 0 ? 'text-red-600' : '' }}">{{ number_format($row->reject_qty) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums {{ $row->missing_qty > 0 ? 'text-amber-600' : '' }}">{{ number_format($row->missing_qty) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-medium">
                            <td colspan="{{ $byDate ? 5 : 4 }}" class="py-2 pr-2">Unit total</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($unitRows->sum('good_qty')) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($unitRows->sum('reject_qty')) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($unitRows->sum('missing_qty')) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </flux:card>
    @empty
        <flux:card>
            <flux:text class="text-center text-zinc-500">No production recorded for the selected filters.</flux:text>
        </flux:card>
    @endforelse

    @if ($rowsByUnit->isNotEmpty())
        <flux:card>
            <div class="flex flex-wrap items-center gap-x-8 gap-y-2 text-sm">
                <span class="font-medium">Grand total:</span>
                <span>Good: <span class="font-semibold tabular-nums">{{ number_format($totals['good']) }}</span> pcs</span>
                <span>Reject: <span class="font-semibold tabular-nums text-red-600">{{ number_format($totals['reject']) }}</span></span>
                <span>Missing: <span class="font-semibold tabular-nums text-amber-600">{{ number_format($totals['missing']) }}</span></span>
            </div>
        </flux:card>
    @endif
    @endif
</div>
