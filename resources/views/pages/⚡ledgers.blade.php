<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\ScopesToAccessibleBranches;
use App\Models\AccountGroup;
use App\Models\Ledger;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Ledgers')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, ScopesToAccessibleBranches, WithPagination;

    public string $search = '';
    public ?int $branchFilter = null;

    public bool $showModal = false;
    public bool $showViewModal = false;
    public ?int $editingId = null;
    public ?int $viewingId = null;

    public ?int $branch_id = null;
    public ?int $account_group_id = null;
    public string $name = '';
    public ?string $code = null;
    public $opening_balance = 0;
    public string $opening_balance_type = 'dr';
    public bool $is_active = true;

    // Party (Sundry Creditor / Debtor) fields
    public ?string $contact_person = null;
    public ?string $contact_number = null;
    public ?string $email = null;
    public ?string $address = null;
    public ?string $area = null;
    public ?string $district = null;
    public ?string $credit_limit = null;

    public function mount(): void
    {
        $this->authorizePage('ledgers.manage');
        $this->branchFilter = $this->accessibleBranchIds()->first();
        $this->branch_id = $this->branchFilter;
    }

    protected function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer'],
            'account_group_id' => ['required', 'exists:account_groups,id'],
            'name' => ['required', 'string', 'max:255', Rule::unique('ledgers', 'name')->where('branch_id', $this->branch_id)->ignore($this->editingId)],
            'code' => ['nullable', 'string', 'max:50'],
            'opening_balance' => ['required', 'numeric', 'min:0'],
            'opening_balance_type' => ['required', Rule::in(['dr', 'cr'])],
            'is_active' => ['boolean'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'area' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedBranchFilter(): void
    {
        $this->resetPage();
    }

    public function getIsPartyGroupProperty(): bool
    {
        return $this->account_group_id
            ? AccountGroup::whereKey($this->account_group_id)->whereNotNull('party_type')->exists()
            : false;
    }

    public function getIsDebtorGroupProperty(): bool
    {
        return $this->account_group_id
            ? AccountGroup::whereKey($this->account_group_id)->where('party_type', 'debtor')->exists()
            : false;
    }

    public function create(): void
    {
        $this->reset(['editingId', 'account_group_id', 'name', 'code', 'opening_balance',
            'contact_person', 'contact_number', 'email', 'address', 'area', 'district', 'credit_limit']);
        $this->opening_balance = 0;
        $this->opening_balance_type = 'dr';
        $this->is_active = true;
        $this->branch_id = $this->branchFilter ?? $this->accessibleBranchIds()->first();
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $l = Ledger::findOrFail($id);
        abort_unless($this->accessibleBranchIds()->contains($l->branch_id), 403);

        $this->editingId = $l->id;
        $this->branch_id = $l->branch_id;
        $this->account_group_id = $l->account_group_id;
        $this->name = $l->name;
        $this->code = $l->code;
        $this->opening_balance = $l->opening_balance;
        $this->opening_balance_type = $l->opening_balance_type;
        $this->is_active = $l->is_active;
        $this->contact_person = $l->contact_person;
        $this->contact_number = $l->contact_number;
        $this->email = $l->email;
        $this->address = $l->address;
        $this->area = $l->area;
        $this->district = $l->district;
        $this->credit_limit = ! is_null($l->credit_limit) ? (string) (float) $l->credit_limit : null;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function show(int $id): void
    {
        $l = Ledger::with(['accountGroup.masterGroup', 'branch'])->findOrFail($id);
        abort_unless($this->accessibleBranchIds()->contains($l->branch_id), 403);

        $this->viewingId = $l->id;
        $this->showViewModal = true;
    }

    public function openEditFromView(): void
    {
        if (! $this->viewingId) {
            return;
        }

        $id = $this->viewingId;
        $this->closeViewModal();
        $this->edit($id);
    }

    public function save(): void
    {
        $data = $this->validate();
        abort_unless($this->accessibleBranchIds()->contains($this->branch_id), 403);

        $party = $this->isPartyGroup;
        $debtor = $this->isDebtorGroup;

        Ledger::updateOrCreate(['id' => $this->editingId], [
            'branch_id' => $data['branch_id'],
            'account_group_id' => $data['account_group_id'],
            'name' => $data['name'],
            'code' => $data['code'] ?: null,
            'opening_balance' => $data['opening_balance'],
            'opening_balance_type' => $data['opening_balance_type'],
            'is_active' => $data['is_active'],
            'contact_person' => $party ? ($data['contact_person'] ?? null) : null,
            'contact_number' => $party ? ($data['contact_number'] ?? null) : null,
            'email' => $party ? ($data['email'] ?? null) : null,
            'address' => $party ? ($data['address'] ?? null) : null,
            'area' => $party ? ($data['area'] ?? null) : null,
            'district' => $party ? ($data['district'] ?? null) : null,
            'credit_limit' => $debtor
                ? (($data['credit_limit'] !== null && $data['credit_limit'] !== '') ? (float) $data['credit_limit'] : null)
                : null,
        ]);

        $this->showModal = false;
        $this->notify($this->editingId ? 'Ledger updated.' : 'Ledger created.');
    }

    public function delete(int $id): void
    {
        $l = Ledger::withCount('entries')->findOrFail($id);
        abort_unless($this->accessibleBranchIds()->contains($l->branch_id), 403);

        if ($l->is_system) {
            $this->notify('System ledgers cannot be deleted.', 'error');

            return;
        }
        if ($l->entries_count > 0) {
            $this->notify('This ledger has journal entries. Deactivate it instead.', 'error');

            return;
        }

        $l->delete();
        $this->notify('Ledger deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function closeViewModal(): void
    {
        $this->showViewModal = false;
        $this->viewingId = null;
    }

    public function with(): array
    {
        $ledgers = Ledger::query()
            ->with(['accountGroup.masterGroup', 'branch'])
            ->whereIn('branch_id', $this->accessibleBranchIds())
            ->when($this->branchFilter, fn ($q) => $q->where('branch_id', $this->branchFilter))
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$this->search}%")
                ->orWhereHas('accountGroup', fn ($g) => $g->where('name', 'like', "%{$this->search}%"))))
            ->orderBy('name')
            ->paginate(15);

        return [
            'ledgers' => $ledgers,
            'branches' => auth()->user()->accessibleBranches(),
            'accountGroups' => AccountGroup::with('masterGroup')->get()
                ->sortBy(fn ($g) => [$g->masterGroup->sort_order, $g->name])->values(),
            'viewingLedger' => $this->viewingId
                ? Ledger::with(['accountGroup.masterGroup', 'branch'])->find($this->viewingId)
                : null,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Ledgers</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto">Add Ledger</flux:button>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:input wire:model.live.debounce.300ms="search" placeholder="Search ledgers…" icon="magnifying-glass" class="max-w-sm" />
        @if ($branches->count() > 1)
            <flux:select wire:model.live="branchFilter" class="max-w-xs">
                @foreach ($branches as $b)
                    <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </div>

    <flux:table :paginate="$ledgers">
        <flux:table.columns>
            <flux:table.column>Name</flux:table.column>
            <flux:table.column>Group</flux:table.column>
            <flux:table.column>Opening Balance</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($ledgers as $ledger)
                <flux:table.row wire:key="ledger-{{ $ledger->id }}">
                    <flux:table.cell>
                        <button type="button" wire:click="show({{ $ledger->id }})" class="font-medium text-zinc-800 hover:underline dark:text-white">
                            {{ $ledger->name }}
                        </button>
                        @if ($ledger->is_system)
                            <flux:badge size="sm" class="ml-2">System</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $ledger->accountGroup->name }}</flux:table.cell>
                    <flux:table.cell>
                        <x-money :amount="$ledger->opening_balance" /> {{ strtoupper($ledger->opening_balance_type) }}
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="$ledger->is_active ? 'lime' : 'zinc'" size="sm">{{ $ledger->is_active ? 'Active' : 'Inactive' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $ledger->id }})" aria-label="Edit" />
                            @unless ($ledger->is_system)
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $ledger->id }})" wire:confirm="Delete this ledger?" aria-label="Delete" />
                            @endunless
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center text-zinc-500">No ledgers found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-lg">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit Ledger' : 'Add Ledger' }}</flux:heading>

            @if ($branches->count() > 1)
                <flux:field>
                    <flux:label>Branch</flux:label>
                    <flux:select wire:model="branch_id">
                        @foreach ($branches as $b)
                            <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="branch_id" />
                </flux:field>
            @endif

            <flux:field>
                <flux:label>Name</flux:label>
                <flux:input wire:model="name" />
                <flux:error name="name" />
            </flux:field>

            <flux:field>
                <flux:label>Account Group</flux:label>
                <flux:select wire:model.live="account_group_id">
                    <flux:select.option value="">Select…</flux:select.option>
                    @foreach ($accountGroups as $ag)
                        <flux:select.option value="{{ $ag->id }}">{{ $ag->masterGroup->name }} › {{ $ag->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="account_group_id" />
            </flux:field>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <flux:field class="sm:col-span-2">
                    <flux:label>Opening Balance</flux:label>
                    <flux:input type="number" step="0.01" wire:model="opening_balance" />
                    <flux:error name="opening_balance" />
                </flux:field>
                <flux:field>
                    <flux:label>Type</flux:label>
                    <flux:select wire:model="opening_balance_type">
                        <flux:select.option value="dr">Dr</flux:select.option>
                        <flux:select.option value="cr">Cr</flux:select.option>
                    </flux:select>
                </flux:field>
            </div>

            @if ($this->isPartyGroup)
                <flux:separator text="Contact details" />
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:field>
                        <flux:label>Contact Person</flux:label>
                        <flux:input wire:model="contact_person" />
                    </flux:field>
                    <flux:field>
                        <flux:label>Contact Number</flux:label>
                        <flux:input wire:model="contact_number" />
                    </flux:field>
                </div>
                <flux:field>
                    <flux:label>Email</flux:label>
                    <flux:input type="email" wire:model="email" />
                    <flux:error name="email" />
                </flux:field>
                <flux:field>
                    <flux:label>Address</flux:label>
                    <flux:input wire:model="address" />
                </flux:field>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:field>
                        <flux:label>Area</flux:label>
                        <flux:input wire:model="area" />
                    </flux:field>
                    <flux:field>
                        <flux:label>District</flux:label>
                        <flux:input wire:model="district" />
                    </flux:field>
                </div>
                @if ($this->isDebtorGroup)
                    <flux:field>
                        <flux:label>Credit Limit (optional)</flux:label>
                        <flux:input type="number" step="0.01" wire:model="credit_limit" />
                        <flux:description>Leave blank to use the system default.</flux:description>
                        <flux:error name="credit_limit" />
                    </flux:field>
                @endif
            @endif

            <flux:switch wire:model="is_active" label="Active" />

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeModal" type="button">Cancel</flux:button>
                <flux:button variant="primary" type="submit">Save</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model="showViewModal" class="w-full max-w-lg">
        @if ($viewingLedger)
            <div class="flex flex-col gap-4">
                <flux:heading size="lg">{{ $viewingLedger->name }}</flux:heading>

                <div class="grid grid-cols-2 gap-4 text-sm">
                    <div>
                        <div class="text-zinc-500">Branch</div>
                        <div class="font-medium">{{ $viewingLedger->branch->name }}</div>
                    </div>
                    <div>
                        <div class="text-zinc-500">Group</div>
                        <div class="font-medium">{{ $viewingLedger->accountGroup->name }}</div>
                    </div>
                    <div>
                        <div class="text-zinc-500">Opening Balance</div>
                        <div class="font-medium"><x-money :amount="$viewingLedger->opening_balance" /> {{ strtoupper($viewingLedger->opening_balance_type) }}</div>
                    </div>
                    <div>
                        <div class="text-zinc-500">Status</div>
                        <div class="font-medium">{{ $viewingLedger->is_active ? 'Active' : 'Inactive' }}</div>
                    </div>
                    @if ($viewingLedger->contact_person || $viewingLedger->contact_number)
                        <div>
                            <div class="text-zinc-500">Contact</div>
                            <div class="font-medium">{{ $viewingLedger->contact_person }} {{ $viewingLedger->contact_number }}</div>
                        </div>
                    @endif
                    @if ($viewingLedger->credit_limit)
                        <div>
                            <div class="text-zinc-500">Credit Limit</div>
                            <div class="font-medium"><x-money :amount="$viewingLedger->credit_limit" /></div>
                        </div>
                    @endif
                </div>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <flux:button variant="ghost" wire:click="closeViewModal" type="button">Close</flux:button>
                    <flux:button variant="primary" wire:click="openEditFromView" type="button">Edit</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
