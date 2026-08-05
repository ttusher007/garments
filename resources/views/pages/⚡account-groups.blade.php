<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AccountGroup;
use App\Models\MasterGroup;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Account Groups')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts;

    public string $search = '';
    public bool $showModal = false;
    public ?int $editingId = null;

    public string $name = '';
    public ?int $master_group_id = null;
    public ?int $parent_id = null;
    public ?string $code = null;
    public ?string $party_type = null;
    public int $sort_order = 0;

    public function mount(): void
    {
        $this->authorizePage('account-groups.manage');
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'master_group_id' => ['required', 'exists:master_groups,id'],
            'parent_id' => ['nullable', 'exists:account_groups,id'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('account_groups', 'code')->ignore($this->editingId)],
            'party_type' => ['nullable', Rule::in(['creditor', 'debtor'])],
            'sort_order' => ['integer', 'min:0'],
        ];
    }

    public function create(): void
    {
        $this->reset(['editingId', 'name', 'master_group_id', 'parent_id', 'code', 'party_type', 'sort_order']);
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $g = AccountGroup::findOrFail($id);
        $this->editingId = $g->id;
        $this->name = $g->name;
        $this->master_group_id = $g->master_group_id;
        $this->parent_id = $g->parent_id;
        $this->code = $g->code;
        $this->party_type = $g->party_type;
        $this->sort_order = $g->sort_order;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function save(): void
    {
        $data = $this->validate();

        // A parent must belong to the same master group.
        if ($this->parent_id) {
            $parent = AccountGroup::find($this->parent_id);
            if ($parent && $parent->master_group_id !== (int) $this->master_group_id) {
                $this->addError('parent_id', 'Parent group must be under the same master group.');

                return;
            }
            if ($this->editingId && in_array($this->parent_id, $this->descendantIds($this->editingId), true)) {
                $this->addError('parent_id', 'A group cannot be nested under itself.');

                return;
            }
        }

        AccountGroup::updateOrCreate(['id' => $this->editingId], [
            'name' => $data['name'],
            'master_group_id' => $data['master_group_id'],
            'parent_id' => $data['parent_id'],
            'code' => $data['code'] ?: null,
            'party_type' => $data['party_type'] ?: null,
            'sort_order' => $data['sort_order'],
        ]);

        $this->showModal = false;
        $this->notify($this->editingId ? 'Account group updated.' : 'Account group created.');
    }

    public function delete(int $id): void
    {
        $g = AccountGroup::withCount(['children', 'ledgers'])->findOrFail($id);

        if ($g->is_system) {
            $this->notify('System groups cannot be deleted.', 'error');

            return;
        }
        if ($g->children_count > 0 || $g->ledgers_count > 0) {
            $this->notify('Remove subgroups and ledgers first.', 'error');

            return;
        }

        $g->delete();
        $this->notify('Account group deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    private function descendantIds(int $id): array
    {
        $ids = [$id];
        foreach (AccountGroup::where('parent_id', $id)->pluck('id') as $childId) {
            $ids = array_merge($ids, $this->descendantIds($childId));
        }

        return $ids;
    }

    public function with(): array
    {
        $groups = AccountGroup::query()
            ->with(['masterGroup', 'parent'])
            ->withCount('ledgers')
            ->when($this->search, fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
            ->get()
            ->sortBy(fn ($g) => [$g->masterGroup->sort_order, $g->sort_order, $g->name])
            ->values();

        $exclude = $this->editingId ? $this->descendantIds($this->editingId) : [];
        $parentOptions = $this->master_group_id
            ? AccountGroup::where('master_group_id', $this->master_group_id)
                ->whereNotIn('id', $exclude)->orderBy('name')->get()
            : collect();

        return [
            'groups' => $groups,
            'masterGroups' => MasterGroup::orderBy('sort_order')->get(),
            'parentOptions' => $parentOptions,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Account Groups</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto">Add Group</flux:button>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" placeholder="Search groups…" icon="magnifying-glass" class="max-w-sm" />

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Name</flux:table.column>
            <flux:table.column>Master Group</flux:table.column>
            <flux:table.column>Party Type</flux:table.column>
            <flux:table.column>Ledgers</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($groups as $group)
                <flux:table.row wire:key="ag-{{ $group->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">
                        {{ $group->path }}
                        @if ($group->is_system)
                            <flux:badge size="sm" class="ml-2">System</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $group->masterGroup->name }}</flux:table.cell>
                    <flux:table.cell class="capitalize">{{ $group->party_type ?: '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $group->ledgers_count }}</flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $group->id }})" aria-label="Edit" />
                            @unless ($group->is_system)
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $group->id }})" wire:confirm="Delete this account group?" aria-label="Delete" />
                            @endunless
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center text-zinc-500">No account groups found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-lg">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit Account Group' : 'Add Account Group' }}</flux:heading>

            <flux:field>
                <flux:label>Name</flux:label>
                <flux:input wire:model="name" />
                <flux:error name="name" />
            </flux:field>

            <flux:field>
                <flux:label>Master Group</flux:label>
                <flux:select wire:model.live="master_group_id">
                    <flux:select.option value="">Select…</flux:select.option>
                    @foreach ($masterGroups as $mg)
                        <flux:select.option value="{{ $mg->id }}">{{ $mg->name }} ({{ ucfirst($mg->nature) }})</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="master_group_id" />
            </flux:field>

            <flux:field>
                <flux:label>Parent Group (optional)</flux:label>
                <flux:select wire:model="parent_id">
                    <flux:select.option value="">None</flux:select.option>
                    @foreach ($parentOptions as $p)
                        <flux:select.option value="{{ $p->id }}">{{ $p->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="parent_id" />
            </flux:field>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Code (optional)</flux:label>
                    <flux:input wire:model="code" />
                    <flux:error name="code" />
                </flux:field>
                <flux:field>
                    <flux:label>Party Type</flux:label>
                    <flux:select wire:model="party_type">
                        <flux:select.option value="">Not a party</flux:select.option>
                        <flux:select.option value="creditor">Creditor (supplier)</flux:select.option>
                        <flux:select.option value="debtor">Debtor (customer)</flux:select.option>
                    </flux:select>
                    <flux:error name="party_type" />
                </flux:field>
            </div>

            <flux:field>
                <flux:label>Sort Order</flux:label>
                <flux:input type="number" wire:model="sort_order" />
                <flux:error name="sort_order" />
            </flux:field>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeModal" type="button">Cancel</flux:button>
                <flux:button variant="primary" type="submit">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
