<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\ScopesToAccessibleBranches;
use App\Models\Journal;
use App\Services\JournalService;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Journal Vouchers')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, ScopesToAccessibleBranches, WithPagination;

    public string $search = '';
    public ?int $branchFilter = null;
    public string $typeFilter = '';
    public string $from = '';
    public string $to = '';

    public function mount(): void
    {
        $this->authorizePage('journals.manage');
    }

    public function updated($prop): void
    {
        if (in_array($prop, ['search', 'branchFilter', 'typeFilter', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function delete(int $id, JournalService $journals): void
    {
        $this->authorizeSuperAdmin();

        $journal = Journal::whereIn('branch_id', $this->accessibleBranchIds())->findOrFail($id);

        if ($journal->source !== 'manual') {
            $this->notify('Auto-generated vouchers cannot be deleted here.', 'error');

            return;
        }

        $journals->delete($journal);
        $this->notify('Voucher deleted.');
    }

    public function editRouteFor(Journal $journal): string
    {
        return match ($journal->voucher_type) {
            'receipt' => route('journals.edit.receipt', $journal),
            'payment' => route('journals.edit.payment', $journal),
            'contra' => route('journals.edit.contra', $journal),
            default => route('journals.edit', $journal),
        };
    }

    public function with(): array
    {
        return [
            'journals' => Journal::query()
                ->with(['branch', 'entries'])
                ->whereIn('branch_id', $this->accessibleBranchIds())
                ->when($this->branchFilter, fn ($q) => $q->where('branch_id', $this->branchFilter))
                ->when($this->typeFilter, fn ($q) => $q->where('voucher_type', $this->typeFilter))
                ->when($this->from, fn ($q) => $q->whereDate('date', '>=', $this->from))
                ->when($this->to, fn ($q) => $q->whereDate('date', '<=', $this->to))
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('journal_no', 'like', "%{$this->search}%")
                    ->orWhere('narration', 'like', "%{$this->search}%")
                    ->orWhere('reference', 'like', "%{$this->search}%")))
                ->orderByDesc('date')->orderByDesc('id')
                ->paginate(15),
            'branches' => auth()->user()->accessibleBranches(),
            'voucherTypes' => Journal::VOUCHER_TYPES,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Journal Vouchers</flux:heading>
        <div class="grid grid-cols-2 gap-2 sm:flex">
            <flux:button href="{{ route('journals.create.receipt') }}" wire:navigate class="w-full sm:w-auto">Receipt</flux:button>
            <flux:button href="{{ route('journals.create.payment') }}" wire:navigate class="w-full sm:w-auto">Payment</flux:button>
            <flux:button href="{{ route('journals.create.contra') }}" wire:navigate class="w-full sm:w-auto">Contra</flux:button>
            <flux:button href="{{ route('journals.create') }}" wire:navigate variant="primary" class="w-full sm:w-auto">Journal</flux:button>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <flux:input wire:model.live.debounce.300ms="search" placeholder="Search…" icon="magnifying-glass" />
        @if ($branches->count() > 1)
            <flux:select wire:model.live="branchFilter">
                <flux:select.option value="">All Branches</flux:select.option>
                @foreach ($branches as $b)
                    <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
        <flux:select wire:model.live="typeFilter">
            <flux:select.option value="">All Types</flux:select.option>
            @foreach ($voucherTypes as $key => $label)
                <flux:select.option value="{{ $key }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:input type="date" wire:model.live="from" />
        <flux:input type="date" wire:model.live="to" />
    </div>

    <flux:table :paginate="$journals">
        <flux:table.columns>
            <flux:table.column>Voucher No</flux:table.column>
            <flux:table.column>Date</flux:table.column>
            <flux:table.column>Type</flux:table.column>
            <flux:table.column>Narration</flux:table.column>
            <flux:table.column>Amount</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($journals as $journal)
                <flux:table.row wire:key="journal-{{ $journal->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $journal->journal_no }}</flux:table.cell>
                    <flux:table.cell>{{ $journal->date->format('d M Y') }}</flux:table.cell>
                    <flux:table.cell><flux:badge size="sm">{{ $journal->voucherLabel() }}</flux:badge></flux:table.cell>
                    <flux:table.cell class="max-w-xs truncate">{{ $journal->narration ?: $journal->reference ?: '—' }}</flux:table.cell>
                    <flux:table.cell><x-money :amount="$journal->totalDebit()" /></flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" href="{{ $this->editRouteFor($journal) }}" wire:navigate aria-label="Edit" />
                            @if (auth()->user()->isSuperAdmin() && $journal->source === 'manual')
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $journal->id }})" wire:confirm="Delete this voucher?" aria-label="Delete" />
                            @endif
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center text-zinc-500">No vouchers found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
