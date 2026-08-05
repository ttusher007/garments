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

new #[Title('Journal Voucher')] class extends Component {
    use AuthorizesAccess, ExcludesDuplicateLineLedgers, PreventsDoubleSubmission, RestrictsEntryDate, ScopesToAccessibleBranches;

    public ?int $journalId = null;

    public ?int $branch_id = null;
    public string $date = '';
    public ?string $reference = null;
    public ?string $narration = null;

    /** @var array<int, array{ledger_id:?int,debit:string,credit:string,narration:?string}> */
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

            $this->journalId = $journal->id;
            $this->branch_id = $journal->branch_id;
            $this->date = $journal->date->toDateString();
            $this->reference = $journal->reference;
            $this->narration = $journal->narration;
            $this->lines = $journal->entries->map(fn ($e) => [
                'ledger_id' => $e->ledger_id,
                'debit' => (float) $e->debit > 0 ? (string) (float) $e->debit : '',
                'credit' => (float) $e->credit > 0 ? (string) (float) $e->credit : '',
                'narration' => $e->narration,
            ])->all();
        } else {
            $this->lines = [$this->emptyLine(), $this->emptyLine()];
        }
    }

    private function emptyLine(): array
    {
        return ['ledger_id' => null, 'debit' => '', 'credit' => '', 'narration' => null];
    }

    public function addLine(): void
    {
        $this->lines[] = $this->emptyLine();
    }

    public function removeLine(int $index): void
    {
        if (count($this->lines) <= 2) {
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
    }

    public function updatedBranchId(): void
    {
        foreach ($this->lines as $i => $line) {
            $this->lines[$i]['ledger_id'] = null;
        }
    }

    public function getTotalsProperty(): array
    {
        $debit = 0.0;
        $credit = 0.0;
        foreach ($this->lines as $line) {
            $debit += (float) ($line['debit'] ?: 0);
            $credit += (float) ($line['credit'] ?: 0);
        }

        return ['debit' => $debit, 'credit' => $credit, 'difference' => round($debit - $credit, 2)];
    }

    public function save(JournalService $service)
    {
        $this->validate([
            'branch_id' => ['required', 'integer'],
            ...$this->entryDateRules('date'),
            'reference' => ['nullable', 'string', 'max:255'],
            'narration' => ['nullable', 'string', 'max:255'],
        ]);
        abort_unless($this->accessibleBranchIds()->contains($this->branch_id), 403);

        if ($this->rejectDuplicateLedgerSelections()) {
            return;
        }

        $header = [
            'branch_id' => $this->branch_id,
            'voucher_type' => 'journal',
            'date' => $this->date,
            'reference' => $this->reference,
            'narration' => $this->narration,
        ];

        try {
            $this->withSubmissionGuard('journal', function () use ($service, $header) {
                if ($this->journalId) {
                    $service->update(Journal::findOrFail($this->journalId), $header, $this->lines, auth()->id());
                } else {
                    $service->post($header, $this->lines, auth()->id());
                }
            });
        } catch (DuplicateSubmissionException $e) {
            $this->addError('lines', 'This voucher was already submitted.');

            return;
        } catch (RuntimeException $e) {
            $this->addError('lines', $e->getMessage());

            return;
        }

        session()->flash('flash', ['type' => 'success', 'message' => $this->journalId ? 'Voucher updated.' : 'Voucher posted.']);

        return $this->redirect(route('journals.manage'), navigate: true);
    }

    public function with(): array
    {
        return [
            'branches' => auth()->user()->accessibleBranches(),
            'ledgers' => $this->branch_id
                ? Ledger::with('accountGroup')
                    ->where('branch_id', $this->branch_id)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get()
                : collect(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <flux:heading size="xl">{{ $journalId ? 'Edit Journal Voucher' : 'New Journal Voucher' }}</flux:heading>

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
        </flux:card>

        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">Voucher Lines</flux:heading>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-2">Ledger</th>
                            <th class="py-2 pr-2">Debit</th>
                            <th class="py-2 pr-2">Credit</th>
                            <th class="py-2 pr-2">Narration</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $i => $line)
                            <tr wire:key="line-{{ $i }}" class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pr-2 min-w-48">
                                    <flux:select wire:model="lines.{{ $i }}.ledger_id" size="sm">
                                        <flux:select.option value="">Select ledger…</flux:select.option>
                                        @foreach ($this->filterLedgersForLine($ledgers, $i) as $l)
                                            <flux:select.option value="{{ $l->id }}">{{ $l->name }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </td>
                                <td class="py-2 pr-2 min-w-28">
                                    <flux:input type="number" step="0.01" size="sm" wire:model="lines.{{ $i }}.debit" />
                                </td>
                                <td class="py-2 pr-2 min-w-28">
                                    <flux:input type="number" step="0.01" size="sm" wire:model="lines.{{ $i }}.credit" />
                                </td>
                                <td class="py-2 pr-2 min-w-40">
                                    <flux:input size="sm" wire:model="lines.{{ $i }}.narration" />
                                </td>
                                <td class="py-2">
                                    <flux:button size="sm" variant="ghost" icon="x-mark" type="button" wire:click="removeLine({{ $i }})" aria-label="Remove line" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-medium">
                            <td class="py-2 pr-2">Total</td>
                            <td class="py-2 pr-2"><x-money :amount="$this->totals['debit']" /></td>
                            <td class="py-2 pr-2"><x-money :amount="$this->totals['credit']" /></td>
                            <td colspan="2" class="py-2 {{ abs($this->totals['difference']) > 0.001 ? 'text-red-600' : 'text-emerald-600' }}">
                                {{ abs($this->totals['difference']) > 0.001 ? 'Difference: '.number_format($this->totals['difference'], 2) : 'Balanced' }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <flux:error name="lines" />

            <flux:button type="button" variant="ghost" icon="plus" wire:click="addLine" class="self-start">Add Line</flux:button>
        </flux:card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <flux:button href="{{ route('journals.manage') }}" wire:navigate variant="ghost" class="w-full sm:w-auto">Cancel</flux:button>
            <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">Save Voucher</flux:button>
        </div>
    </form>
</div>
