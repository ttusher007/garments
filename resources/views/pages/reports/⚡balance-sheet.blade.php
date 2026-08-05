<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\ScopesToAccessibleBranches;
use App\Models\Branch;
use App\Services\AccountingReportService;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Balance Sheet')] class extends Component {
    use AuthorizesAccess, ScopesToAccessibleBranches;

    public string $scope = 'all';
    public string $from = '';
    public string $to = '';

    public function mount(): void
    {
        $this->authorizePage('accounts.reports');
        $this->from = Carbon::now()->startOfMonth()->toDateString();
        $this->to = Carbon::now()->endOfMonth()->toDateString();
    }

    /** @return array<int> */
    private function branchIds(): array
    {
        if ($this->scope === 'all') {
            return $this->accessibleBranchIds()->all();
        }
        $id = (int) $this->scope;

        return $this->accessibleBranchIds()->contains($id) ? [$id] : [];
    }

    public function scopeLabel(): string
    {
        if ($this->scope === 'all') {
            return 'All Branches (Consolidated)';
        }

        return Branch::whereKey((int) $this->scope)->value('name') ?? 'Branch';
    }

    public function with(AccountingReportService $service): array
    {
        $branchIds = $this->branchIds();

        return [
            'bs' => $service->balanceSheet($branchIds, $this->from ?: null, $this->to),
            'branches' => auth()->user()->accessibleBranches(),
            'scopeLabel' => $this->scopeLabel(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">Balance Sheet</flux:heading>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @if ($branches->count() > 1)
            <flux:select wire:model.live="scope">
                <flux:select.option value="all">All Branches</flux:select.option>
                @foreach ($branches as $b)
                    <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
        <flux:input type="date" wire:model.live="to" />
    </div>

    <flux:card class="flex flex-col gap-6">
        <div class="flex items-center justify-between">
            <div>
                <flux:heading size="sm">{{ $scopeLabel }}</flux:heading>
                <flux:subheading>As at {{ \Illuminate\Support\Carbon::parse($to)->format('d M Y') }}</flux:subheading>
            </div>
            <flux:badge :color="$bs['balanced'] ? 'lime' : 'red'">{{ $bs['balanced'] ? 'Balanced' : 'Out of balance: '.number_format($bs['difference'], 2) }}</flux:badge>
        </div>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-2">
            <div>
                <div class="mb-2 flex items-center justify-between border-b border-zinc-200 pb-2 font-medium dark:border-zinc-700">
                    <span>Assets</span>
                    <span><x-money :amount="$bs['assets_total']" /></span>
                </div>
                @foreach ($bs['assets'] as $g)
                    <div class="flex items-center justify-between py-1 text-sm">
                        <span class="text-zinc-600 dark:text-zinc-300">{{ $g['group'] }}</span>
                        <span><x-money :amount="$g['amount']" /></span>
                    </div>
                @endforeach
            </div>

            <div>
                <div class="mb-2 flex items-center justify-between border-b border-zinc-200 pb-2 font-medium dark:border-zinc-700">
                    <span>Liabilities</span>
                    <span><x-money :amount="$bs['liabilities_total']" /></span>
                </div>
                @foreach ($bs['liabilities'] as $g)
                    <div class="flex items-center justify-between py-1 text-sm">
                        <span class="text-zinc-600 dark:text-zinc-300">{{ $g['group'] }}</span>
                        <span><x-money :amount="$g['amount']" /></span>
                    </div>
                @endforeach

                <div class="mt-4 mb-2 flex items-center justify-between border-b border-zinc-200 pb-2 font-medium dark:border-zinc-700">
                    <span>Equity</span>
                    <span><x-money :amount="$bs['equity_total']" /></span>
                </div>
                @foreach ($bs['equity'] as $g)
                    <div class="flex items-center justify-between py-1 text-sm">
                        <span class="text-zinc-600 dark:text-zinc-300">{{ $g['group'] }}</span>
                        <span><x-money :amount="$g['amount']" /></span>
                    </div>
                @endforeach
                <div class="flex items-center justify-between py-1 text-sm">
                    <span class="text-zinc-600 dark:text-zinc-300">Net Profit (current)</span>
                    <span><x-money :amount="$bs['net_profit']" /></span>
                </div>

                <div class="mt-4 flex items-center justify-between border-t border-zinc-200 pt-2 font-semibold dark:border-zinc-700">
                    <span>Total Equity &amp; Liabilities</span>
                    <span><x-money :amount="$bs['equity_liabilities_total']" /></span>
                </div>
            </div>
        </div>
    </flux:card>
</div>
