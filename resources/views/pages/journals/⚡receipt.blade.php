<?php

use App\Exceptions\DuplicateSubmissionException;
use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\ExcludesDuplicateLineLedgers;
use App\Livewire\Concerns\PreventsDoubleSubmission;
use App\Livewire\Concerns\RestrictsEntryDate;
use App\Livewire\Concerns\ScopesToAccessibleBranches;
use App\Models\Journal;
use App\Models\Ledger;
use App\Services\JournalService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Receipt Voucher')] class extends Component {
    use AuthorizesAccess, ExcludesDuplicateLineLedgers, PreventsDoubleSubmission, RestrictsEntryDate, ScopesToAccessibleBranches;

    public ?int $journalId = null;
    public ?int $branch_id = null;
    public string $date = '';
    public ?string $reference = null;
    public ?string $narration = null;
    public ?int $receiving_ledger_id = null;

    /** @var array<int, array{ledger_id:?int,amount:string,narration:?string}> */
    public array $lines = [];

    public function mount(?Journal $journal = null): void
    {
        $this->authorizePage('journals.manage');
        $this->newSubmissionToken();
        $this->date = $this->defaultEntryDate();
        $this->branch_id = $this->accessibleBranchIds()->first();

        if ($journal && $journal->exists) {
            $this->authorizeSuperAdmin();
            abort_unless($this->accessibleBranchIds()->contains($journal->branch_id), 403);
            abort_if($journal->source !== 'manual', 403, 'Auto-generated vouchers cannot be edited.');
            abort_unless($journal->voucher_type === 'receipt', 422, 'Wrong voucher type for this form.');

            $this->journalId = $journal->id;
            $this->branch_id = $journal->branch_id;
            $this->date = $journal->date->toDateString();
            $this->reference = $journal->reference;
            $this->narration = $journal->narration;

            foreach ($journal->entries as $entry) {
                if ((float) $entry->debit > 0) {
                    $this->receiving_ledger_id = $entry->ledger_id;
                } else {
                    $this->lines[] = [
                        'ledger_id' => $entry->ledger_id,
                        'amount' => (string) (float) $entry->credit,
                        'narration' => $entry->narration,
                    ];
                }
            }
            if (empty($this->lines)) {
                $this->lines = [$this->emptyLine()];
            }
        } else {
            $this->lines = [$this->emptyLine()];
        }
    }

    private function emptyLine(): array
    {
        return ['ledger_id' => null, 'amount' => '', 'narration' => null];
    }

    public function addLine(): void
    {
        $this->lines[] = $this->emptyLine();
    }

    public function removeLine(int $index): void
    {
        if (count($this->lines) <= 1) {
            return;
        }
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function updatedDate(): void
    {
        $this->enforceTodayEntryDate('date');
    }

    public function updated($property): void
    {
        $this->handleLineLedgerPropertyUpdate($property);

        if ($property === 'receiving_ledger_id') {
            $this->clearLinesMatchingLedger($this->receiving_ledger_id);
        }
    }

    public function updatedBranchId(): void
    {
        $this->receiving_ledger_id = null;
        foreach ($this->lines as $i => $line) {
            $this->lines[$i]['ledger_id'] = null;
        }
    }

    public function getTotalProperty(): float
    {
        return array_sum(array_map(fn ($l) => (float) ($l['amount'] ?: 0), $this->lines));
    }

    public function save(JournalService $service)
    {
        $this->validate([
            'branch_id' => ['required', 'integer'],
            ...$this->entryDateRules('date'),
            'receiving_ledger_id' => ['required', 'integer'],
            'lines.*.ledger_id' => ['required', 'integer'],
            'lines.*.amount' => ['required', 'numeric', 'min:0.01'],
        ]);
        abort_unless($this->accessibleBranchIds()->contains($this->branch_id), 403);

        if ($this->rejectDuplicateLedgerSelections($this->receiving_ledger_id)) {
            return;
        }

        $total = $this->total;
        $journalLines = [
            ['ledger_id' => $this->receiving_ledger_id, 'debit' => $total, 'credit' => 0, 'narration' => null],
            ...array_map(fn ($l) => [
                'ledger_id' => $l['ledger_id'],
                'debit' => 0,
                'credit' => (float) $l['amount'],
                'narration' => $l['narration'],
            ], $this->lines),
        ];

        $header = [
            'branch_id' => $this->branch_id,
            'voucher_type' => 'receipt',
            'date' => $this->date,
            'reference' => $this->reference,
            'narration' => $this->narration,
        ];

        try {
            $this->withSubmissionGuard('journal', function () use ($service, $header, $journalLines) {
                if ($this->journalId) {
                    $service->update(Journal::findOrFail($this->journalId), $header, $journalLines, auth()->id());
                } else {
                    $service->post($header, $journalLines, auth()->id());
                }
            });
        } catch (DuplicateSubmissionException $e) {
            $this->addError('lines', 'This voucher was already submitted.');

            return;
        } catch (RuntimeException $e) {
            $this->addError('lines', $e->getMessage());

            return;
        }

        session()->flash('flash', ['type' => 'success', 'message' => $this->journalId ? 'Receipt voucher updated.' : 'Receipt voucher posted.']);

        return $this->redirect(route('journals.manage'), navigate: true);
    }

    private function cashBankLedgers()
    {
        if (! $this->branch_id) {
            return collect();
        }

        return Ledger::where('branch_id', $this->branch_id)
            ->where('is_active', true)
            ->whereHas('accountGroup', fn ($q) => $q->whereIn('code', ['AG-CASH', 'AG-BANK']))
            ->with('accountGroup')->orderBy('name')->get();
    }

    public function with(): array
    {
        return [
            'branches' => auth()->user()->accessibleBranches(),
            'cashBankLedgers' => $this->cashBankLedgers(),
            'otherLedgers' => $this->branch_id
                ? Ledger::with('accountGroup')
                    ->where('branch_id', $this->branch_id)
                    ->where('is_active', true)
                    ->whereHas('accountGroup', fn ($q) => $q->whereNotIn('code', ['AG-CASH', 'AG-BANK']))
                    ->orderBy('name')->get()
                : collect(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">{{ $journalId ? 'Edit Receipt Voucher' : 'New Receipt Voucher' }}</flux:heading>

    <form wire:submit="save" class="flex flex-col gap-6">
        <flux:card class="flex flex-col gap-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @if ($branches->count() > 1)
                    <flux:field>
                        <flux:label>Branch</flux:label>
                        <flux:select wire:model.live="branch_id">
                            @foreach ($branches as $b)
                                <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </flux:field>
                @endif
                <flux:field>
                    <flux:label>Date</flux:label>
                    <flux:input type="date" wire:model.live="date" :disabled="! $this->canChangeEntryDate" />
                    <flux:error name="date" />
                </flux:field>
                <flux:field>
                    <flux:label>Reference</flux:label>
                    <flux:input wire:model="reference" />
                </flux:field>
                <flux:field>
                    <flux:label>Narration</flux:label>
                    <flux:input wire:model="narration" />
                </flux:field>
            </div>

            <flux:field>
                <flux:label>Receive Into (Cash/Bank)</flux:label>
                <flux:select wire:model="receiving_ledger_id">
                    <flux:select.option value="">Select…</flux:select.option>
                    @foreach ($cashBankLedgers as $l)
                        <flux:select.option value="{{ $l->id }}">{{ $l->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="receiving_ledger_id" />
            </flux:field>
        </flux:card>

        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">Received From</flux:heading>

            <div class="flex flex-col gap-3">
                @foreach ($lines as $i => $line)
                    <div wire:key="line-{{ $i }}" class="grid grid-cols-1 gap-2 sm:grid-cols-[2fr_1fr_2fr_auto] sm:items-end">
                        <flux:field>
                            <flux:label class="sm:sr-only">Ledger</flux:label>
                            <flux:select wire:model="lines.{{ $i }}.ledger_id">
                                <flux:select.option value="">Select ledger…</flux:select.option>
                                @foreach ($this->filterLedgersForLine($otherLedgers, $i, $receiving_ledger_id) as $l)
                                    <flux:select.option value="{{ $l->id }}">{{ $l->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </flux:field>
                        <flux:field>
                            <flux:label class="sm:sr-only">Amount</flux:label>
                            <flux:input type="number" step="0.01" wire:model="lines.{{ $i }}.amount" placeholder="Amount" />
                        </flux:field>
                        <flux:field>
                            <flux:label class="sm:sr-only">Narration</flux:label>
                            <flux:input wire:model="lines.{{ $i }}.narration" placeholder="Narration" />
                        </flux:field>
                        <flux:button variant="ghost" icon="x-mark" type="button" wire:click="removeLine({{ $i }})" aria-label="Remove line" />
                    </div>
                @endforeach
            </div>

            <flux:error name="lines" />

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <flux:button type="button" variant="ghost" icon="plus" wire:click="addLine" class="self-start">Add Line</flux:button>
                <div class="text-sm font-medium">Total: <x-money :amount="$this->total" /></div>
            </div>
        </flux:card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <flux:button href="{{ route('journals.manage') }}" wire:navigate variant="ghost" class="w-full sm:w-auto">Cancel</flux:button>
            <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">Save Receipt</flux:button>
        </div>
    </form>
</div>
