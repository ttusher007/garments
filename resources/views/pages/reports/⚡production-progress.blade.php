<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Models\Color;
use App\Models\ProductionStage;
use App\Models\ProductionUnit;
use App\Models\SalesOrder;
use App\Models\Style;
use App\Services\ProductionReportService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Production Progress')] class extends Component {
    use AuthorizesAccess;

    public ?int $unit_id = null;
    public string $from = '';
    public string $to = '';
    public ?int $style_id = null;
    public ?int $color_id = null;
    public ?int $stage_id = null;
    public ?int $order_id = null;
    public bool $byDate = true;

    public function mount(): void
    {
        $this->authorizePage('production.reports');
        $this->from = now()->toDateString();
        $this->to = now()->toDateString();
    }

    public function with(ProductionReportService $service): array
    {
        $rows = $service->progress([
            'unit_id' => $this->unit_id,
            'from' => $this->from ?: null,
            'to' => $this->to ?: null,
            'style_id' => $this->style_id,
            'color_id' => $this->color_id,
            'stage_id' => $this->stage_id,
            'order_id' => $this->order_id,
        ], $this->byDate);

        return [
            'rowsByUnit' => $rows->groupBy('unit_id'),
            'totals' => [
                'good' => (int) $rows->sum('good_qty'),
                'reject' => (int) $rows->sum('reject_qty'),
                'missing' => (int) $rows->sum('missing_qty'),
            ],
            'units' => ProductionUnit::orderBy('type')->orderBy('name')->get(['id', 'name', 'type']),
            'styles' => Style::orderBy('style_no')->get(['id', 'style_no', 'name']),
            'colors' => Color::active()->orderBy('name')->get(['id', 'name']),
            'stages' => ProductionStage::ordered()->get(['id', 'name']),
            'orders' => SalesOrder::orderBy('order_no')->get(['id', 'order_no']),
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
        <flux:switch wire:model.live="byDate" label="Show date-wise rows" />
    </flux:card>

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
</div>
