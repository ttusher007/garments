<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Services\InventoryReportService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Stock Report')] class extends Component {
    use AuthorizesAccess;

    public string $category = '';

    public function mount(): void
    {
        $this->authorizePage('inventory.reports');
    }

    public function with(InventoryReportService $service): array
    {
        $rows = $service->stockSummary($this->category ?: null);

        return [
            'rows' => $rows,
            'totalValue' => $rows->sum('stock_value'),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Raw Material Stock</flux:heading>
        <flux:select wire:model.live="category" class="max-w-48">
            <flux:select.option value="">All categories</flux:select.option>
            @foreach (\App\Models\Item::CATEGORIES as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:card>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                        <th class="py-2 pr-2">Item</th>
                        <th class="py-2 pr-2">Category</th>
                        <th class="py-2 pr-2">Unit</th>
                        <th class="py-2 pr-2 text-right">Received</th>
                        <th class="py-2 pr-2 text-right">Issued</th>
                        <th class="py-2 pr-2 text-right">Adjusted</th>
                        <th class="py-2 pr-2 text-right">In Stock</th>
                        <th class="py-2 pr-2 text-right">Value (৳)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr class="border-b border-zinc-100 dark:border-zinc-800">
                            <td class="py-2 pr-2 font-medium text-zinc-800 dark:text-white">{{ $row->name }} <span class="text-zinc-400">({{ $row->code }})</span></td>
                            <td class="py-2 pr-2">{{ \App\Models\Item::CATEGORIES[$row->category] ?? $row->category }}</td>
                            <td class="py-2 pr-2">{{ $row->uom }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->total_in, 2) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->total_out, 2) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->total_adjusted, 2) }}</td>
                            <td class="py-2 pr-2 text-right font-semibold tabular-nums {{ $row->stock < 0 ? 'text-red-600' : '' }}">{{ number_format($row->stock, 2) }}</td>
                            <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($row->stock_value, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-4 text-center text-zinc-500">No items found. Add items and record stock entries first.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($rows->isNotEmpty())
                    <tfoot>
                        <tr class="font-medium">
                            <td colspan="7" class="py-2 pr-2 text-right">Total stock value</td>
                            <td class="py-2 pr-2 text-right tabular-nums">৳ {{ number_format($totalValue, 2) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </flux:card>
</div>
