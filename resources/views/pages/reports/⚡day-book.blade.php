<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\ScopesToAccessibleBranches;
use App\Models\Branch;
use App\Services\AccountingReportService;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Day Book')] class extends Component {
    use AuthorizesAccess, ScopesToAccessibleBranches;

    public string $scope = 'all';
    public string $from = '';
    public string $to = '';

    public function mount(): void
    {
        $this->authorizePage('accounts.reports');
        $this->from = Carbon::now()->toDateString();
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
        $entries = $service->dayBook($this->branchIds(), $this->from, $this->to);

        return [
            'entries' => $entries,
            'totalDebit' => $entries->sum(fn ($j) => $j->totalDebit()),
            'branches' => auth()->user()->accessibleBranches(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">Day Book</flux:heading>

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

    <div class="flex flex-col gap-4">
        @forelse ($entries as $journal)
            <flux:card wire:key="db-{{ $journal->id }}" class="flex flex-col gap-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="font-medium text-zinc-800 dark:text-white">{{ $journal->journal_no }}</span>
                        <flux:badge size="sm" class="ml-2">{{ $journal->voucherLabel() }}</flux:badge>
                        @if ($branches->count() > 1)
                            <flux:badge size="sm" color="zinc">{{ $journal->branch->name }}</flux:badge>
                        @endif
                    </div>
                    <div class="text-sm text-zinc-500">{{ $journal->date->format('d M Y') }}</div>
                </div>
                @if ($journal->narration)
                    <div class="text-sm text-zinc-500">{{ $journal->narration }}</div>
                @endif
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[420px] text-sm">
                        <tbody>
                            @foreach ($journal->entries as $entry)
                                <tr class="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
                                    <td class="py-1.5 pr-2">{{ $entry->ledger->name }}</td>
                                    <td class="py-1.5 pr-2 text-right">{{ $entry->debit > 0 ? number_format($entry->debit, 2) : '' }}</td>
                                    <td class="py-1.5 text-right">{{ $entry->credit > 0 ? number_format($entry->credit, 2) : '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </flux:card>
        @empty
            <flux:callout icon="information-circle" color="zinc">No vouchers in this period.</flux:callout>
        @endforelse
    </div>

    @if ($entries->isNotEmpty())
        <div class="text-right text-sm font-medium">Total: <x-money :amount="$totalDebit" /></div>
    @endif
</div>
