<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\ScopesToAccessibleBranches;
use App\Models\Branch;
use App\Services\AccountingReportService;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profit & Loss')] class extends Component {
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
            'pl' => $service->profitAndLoss($branchIds, $this->from ?: null, $this->to),
            'branchProfit' => $this->scope === 'all'
                ? $service->branchProfitSummary($branchIds, $this->from ?: null, $this->to)
                : [],
            'branches' => auth()->user()->accessibleBranches(),
            'scopeLabel' => $this->scopeLabel(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">Profit &amp; Loss</flux:heading>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @if ($branches->count() > 1)
            <flux:select wire:model.live="scope">
                <flux:select.option value="all">All Branches</flux:select.option>
                @foreach ($branches as $b)
                    <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
        <flux:input type="date" wire:model.live="from" />
        <flux:input type="date" wire:model.live="to" />
    </div>

    <flux:card class="flex flex-col gap-6">
        <div>
            <flux:heading size="sm">{{ $scopeLabel }}</flux:heading>
            <flux:subheading>{{ \Illuminate\Support\Carbon::parse($from)->format('d M Y') }} — {{ \Illuminate\Support\Carbon::parse($to)->format('d M Y') }}</flux:subheading>
        </div>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-2">
            <div>
                <div class="mb-2 flex items-center justify-between border-b border-zinc-200 pb-2 font-medium dark:border-zinc-700">
                    <span>Revenue</span>
                    <span><x-money :amount="$pl['revenue_total']" /></span>
                </div>
                @foreach ($pl['revenue'] as $g)
                    <div class="flex items-center justify-between py-1 text-sm">
                        <span class="text-zinc-600 dark:text-zinc-300">{{ $g['group'] }}</span>
                        <span><x-money :amount="$g['amount']" /></span>
                    </div>
                @endforeach

                <div class="mt-4 mb-2 flex items-center justify-between border-b border-zinc-200 pb-2 font-medium dark:border-zinc-700">
                    <span>Cost of Sales</span>
                    <span><x-money :amount="$pl['cogs_total']" /></span>
                </div>
                @foreach ($pl['cogs'] as $g)
                    <div class="flex items-center justify-between py-1 text-sm">
                        <span class="text-zinc-600 dark:text-zinc-300">{{ $g['group'] }}</span>
                        <span><x-money :amount="$g['amount']" /></span>
                    </div>
                @endforeach

                <div class="mt-4 flex items-center justify-between border-t border-zinc-200 pt-2 font-semibold dark:border-zinc-700">
                    <span>Gross Profit</span>
                    <span><x-money :amount="$pl['gross_profit']" /></span>
                </div>
            </div>

            <div>
                <div class="mb-2 flex items-center justify-between border-b border-zinc-200 pb-2 font-medium dark:border-zinc-700">
                    <span>Other Income</span>
                    <span><x-money :amount="$pl['other_income_total']" /></span>
                </div>
                @foreach ($pl['other_income'] as $g)
                    <div class="flex items-center justify-between py-1 text-sm">
                        <span class="text-zinc-600 dark:text-zinc-300">{{ $g['group'] }}</span>
                        <span><x-money :amount="$g['amount']" /></span>
                    </div>
                @endforeach

                <div class="mt-4 mb-2 flex items-center justify-between border-b border-zinc-200 pb-2 font-medium dark:border-zinc-700">
                    <span>Operating Expenses</span>
                    <span><x-money :amount="$pl['operating_expense_total']" /></span>
                </div>
                @foreach ($pl['operating_expense'] as $g)
                    <div class="flex items-center justify-between py-1 text-sm">
                        <span class="text-zinc-600 dark:text-zinc-300">{{ $g['group'] }}</span>
                        <span><x-money :amount="$g['amount']" /></span>
                    </div>
                @endforeach

                <div class="mt-4 flex items-center justify-between border-t border-zinc-200 pt-2 text-lg font-semibold dark:border-zinc-700">
                    <span>Net Profit</span>
                    <span class="{{ $pl['net_profit'] < 0 ? 'text-red-600' : 'text-emerald-600' }}"><x-money :amount="$pl['net_profit']" /></span>
                </div>
            </div>
        </div>
    </flux:card>

    @if (! empty($branchProfit))
        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">Net Profit by Branch</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Branch</flux:table.column>
                    <flux:table.column>Net Profit</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($branchProfit as $row)
                        <flux:table.row wire:key="bp-{{ $row['branch_id'] }}">
                            <flux:table.cell>{{ $row['name'] }}</flux:table.cell>
                            <flux:table.cell class="{{ $row['net_profit'] < 0 ? 'text-red-600' : '' }}"><x-money :amount="$row['net_profit']" /></flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endif
</div>
