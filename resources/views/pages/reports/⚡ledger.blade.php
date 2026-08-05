<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\ScopesToAccessibleBranches;
use App\Models\AccountGroup;
use App\Models\Ledger;
use App\Services\AccountingReportService;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Ledger Report')] class extends Component {
    use AuthorizesAccess, ScopesToAccessibleBranches;

    public ?int $branchId = null;
    public ?int $accountGroupId = null;
    /** '' = none selected, 'all' = every ledger in the group, otherwise a ledger id. */
    public string $ledgerId = '';
    public string $from = '';
    public string $to = '';

    public function mount(): void
    {
        $this->authorizePage('accounts.reports');
        $this->branchId = $this->accessibleBranchIds()->first();
        $this->from = Carbon::now()->startOfMonth()->toDateString();
        $this->to = Carbon::now()->toDateString();
    }

    public function updatedBranchId(): void
    {
        $this->accountGroupId = null;
        $this->ledgerId = '';
    }

    public function updatedAccountGroupId(): void
    {
        $this->ledgerId = '';
    }

    private function groupBelongsToBranch(int $accountGroupId): bool
    {
        return $this->branchId
            && Ledger::where('account_group_id', $accountGroupId)
                ->where('branch_id', $this->branchId)->exists();
    }

    private function resolveStatement(AccountingReportService $service): ?array
    {
        if (! ctype_digit($this->ledgerId)) {
            return null;
        }
        $ledger = Ledger::find((int) $this->ledgerId);
        if (! $ledger || ! $this->accessibleBranchIds()->contains($ledger->branch_id)) {
            return null;
        }

        return $service->ledgerStatement((int) $this->ledgerId, $this->from ?: null, $this->to);
    }

    private function resolveSummary(AccountingReportService $service): ?array
    {
        if ($this->ledgerId !== 'all' || ! $this->accountGroupId || ! $this->branchId) {
            return null;
        }
        if (! $this->groupBelongsToBranch($this->accountGroupId)) {
            return null;
        }

        return $service->accountGroupSummary($this->accountGroupId, [$this->branchId], $this->from ?: null, $this->to);
    }

    public function with(AccountingReportService $service): array
    {
        $accountGroups = $this->branchId
            ? AccountGroup::whereHas('ledgers', fn ($q) => $q->where('branch_id', $this->branchId))
                ->orderBy('name')->get(['id', 'name'])
            : collect();

        $ledgers = $this->branchId && $this->accountGroupId
            ? Ledger::where('branch_id', $this->branchId)
                ->where('account_group_id', $this->accountGroupId)
                ->orderBy('name')->get(['id', 'name'])
            : collect();

        return [
            'statement' => $this->resolveStatement($service),
            'summary' => $this->resolveSummary($service),
            'branches' => auth()->user()->accessibleBranches(),
            'accountGroups' => $accountGroups,
            'ledgers' => $ledgers,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">Ledger Report</flux:heading>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
        @if ($branches->count() > 1)
            <flux:select wire:model.live="branchId">
                @foreach ($branches as $b)
                    <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
        <flux:select wire:model.live="accountGroupId">
            <flux:select.option value="">Select group…</flux:select.option>
            @foreach ($accountGroups as $g)
                <flux:select.option value="{{ $g->id }}">{{ $g->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="ledgerId">
            <flux:select.option value="">Select ledger…</flux:select.option>
            @if ($accountGroupId)
                <flux:select.option value="all">All ledgers in group</flux:select.option>
            @endif
            @foreach ($ledgers as $l)
                <flux:select.option value="{{ $l->id }}">{{ $l->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:input type="date" wire:model.live="from" />
        <flux:input type="date" wire:model.live="to" />
    </div>

    @if ($statement)
        <flux:card class="flex flex-col gap-4">
            <div>
                <flux:heading size="sm">{{ $statement['ledger']->name }}</flux:heading>
                <flux:subheading>{{ $statement['ledger']->accountGroup->name }} · {{ $statement['ledger']->branch->name }}</flux:subheading>
            </div>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Date</flux:table.column>
                    <flux:table.column>Voucher</flux:table.column>
                    <flux:table.column>Narration</flux:table.column>
                    <flux:table.column>Debit</flux:table.column>
                    <flux:table.column>Credit</flux:table.column>
                    <flux:table.column>Balance</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="font-medium">Opening Balance</flux:table.cell>
                        <flux:table.cell class="font-medium"><x-money :amount="abs($statement['opening'])" /> {{ $statement['opening'] < 0 ? 'CR' : 'DR' }}</flux:table.cell>
                    </flux:table.row>
                    @forelse ($statement['rows'] as $row)
                        <flux:table.row wire:key="ls-{{ $row->journal_id }}-{{ $loop->index }}">
                            <flux:table.cell>{{ \Illuminate\Support\Carbon::parse($row->date)->format('d M Y') }}</flux:table.cell>
                            <flux:table.cell>{{ $row->journal_no }}</flux:table.cell>
                            <flux:table.cell class="max-w-xs truncate">{{ $row->display_narration }}</flux:table.cell>
                            <flux:table.cell>{{ $row->debit > 0 ? number_format($row->debit, 2) : '' }}</flux:table.cell>
                            <flux:table.cell>{{ $row->credit > 0 ? number_format($row->credit, 2) : '' }}</flux:table.cell>
                            <flux:table.cell><x-money :amount="abs($row->balance)" /> {{ $row->balance < 0 ? 'CR' : 'DR' }}</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6" class="text-center text-zinc-500">No transactions in this period.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                    <flux:table.row>
                        <flux:table.cell colspan="3" class="font-medium">Closing Balance</flux:table.cell>
                        <flux:table.cell class="font-medium">{{ number_format($statement['total_debit'], 2) }}</flux:table.cell>
                        <flux:table.cell class="font-medium">{{ number_format($statement['total_credit'], 2) }}</flux:table.cell>
                        <flux:table.cell class="font-medium"><x-money :amount="abs($statement['closing'])" /> {{ $statement['closing'] < 0 ? 'CR' : 'DR' }}</flux:table.cell>
                    </flux:table.row>
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @elseif ($summary)
        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">{{ $summary['group']->name }} — All Ledgers</flux:heading>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Ledger</flux:table.column>
                    <flux:table.column>Opening</flux:table.column>
                    <flux:table.column>Debit</flux:table.column>
                    <flux:table.column>Credit</flux:table.column>
                    <flux:table.column>Closing</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($summary['rows'] as $row)
                        <flux:table.row wire:key="sm-{{ $row->ledger->id }}">
                            <flux:table.cell>{{ $row->ledger->name }}</flux:table.cell>
                            <flux:table.cell><x-money :amount="abs($row->opening)" /> {{ $row->opening < 0 ? 'CR' : 'DR' }}</flux:table.cell>
                            <flux:table.cell>{{ number_format($row->debit, 2) }}</flux:table.cell>
                            <flux:table.cell>{{ number_format($row->credit, 2) }}</flux:table.cell>
                            <flux:table.cell><x-money :amount="abs($row->closing)" /> {{ $row->closing < 0 ? 'CR' : 'DR' }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                    <flux:table.row>
                        <flux:table.cell class="font-medium">Total</flux:table.cell>
                        <flux:table.cell></flux:table.cell>
                        <flux:table.cell class="font-medium">{{ number_format($summary['total_debit'], 2) }}</flux:table.cell>
                        <flux:table.cell class="font-medium">{{ number_format($summary['total_credit'], 2) }}</flux:table.cell>
                        <flux:table.cell class="font-medium"><x-money :amount="abs($summary['total_closing'])" /></flux:table.cell>
                    </flux:table.row>
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @else
        <flux:callout icon="information-circle" color="zinc">Select a ledger, or an account group and "All ledgers in group", to see a statement.</flux:callout>
    @endif
</div>
