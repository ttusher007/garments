<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\ScopesToAccessibleBranches;
use App\Models\Branch;
use App\Services\AccountingReportService;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Trial Balance')] class extends Component {
    use AuthorizesAccess, ScopesToAccessibleBranches;

    public string $scope = 'all';
    public string $to = '';

    public function mount(): void
    {
        $this->authorizePage('accounts.reports');
        $this->to = Carbon::now()->toDateString();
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

    public function with(AccountingReportService $service): array
    {
        return [
            'tb' => $service->trialBalance($this->branchIds(), $this->to),
            'branches' => auth()->user()->accessibleBranches(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">Trial Balance</flux:heading>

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

    <flux:card class="flex flex-col gap-4">
        <div class="flex items-center justify-between">
            <flux:heading size="sm">As at {{ \Illuminate\Support\Carbon::parse($to)->format('d M Y') }}</flux:heading>
            <flux:badge :color="$tb['balanced'] ? 'lime' : 'red'">{{ $tb['balanced'] ? 'Balanced' : 'Out of balance' }}</flux:badge>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>Ledger</flux:table.column>
                <flux:table.column>Group</flux:table.column>
                <flux:table.column>Debit</flux:table.column>
                <flux:table.column>Credit</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($tb['lines'] as $i => $line)
                    <flux:table.row wire:key="tb-{{ $i }}">
                        <flux:table.cell>{{ $line['ledger'] }}</flux:table.cell>
                        <flux:table.cell class="text-zinc-500">{{ $line['group'] }}</flux:table.cell>
                        <flux:table.cell>{{ $line['debit'] > 0 ? number_format($line['debit'], 2) : '' }}</flux:table.cell>
                        <flux:table.cell>{{ $line['credit'] > 0 ? number_format($line['credit'], 2) : '' }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="4" class="text-center text-zinc-500">No ledger balances yet.</flux:table.cell>
                    </flux:table.row>
                @endforelse
                <flux:table.row>
                    <flux:table.cell colspan="2" class="font-medium">Total</flux:table.cell>
                    <flux:table.cell class="font-medium">{{ number_format($tb['total_debit'], 2) }}</flux:table.cell>
                    <flux:table.cell class="font-medium">{{ number_format($tb['total_credit'], 2) }}</flux:table.cell>
                </flux:table.row>
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>
