<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Branch;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Branches')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public string $search = '';
    public bool $showModal = false;
    public ?int $editingId = null;

    public string $name = '';
    public string $code = '';
    public string $city = '';
    public string $address = '';
    public string $phone = '';
    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorizePage('branches.manage');
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', Rule::unique('branches', 'code')->ignore($this->editingId)],
            'city' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'is_active' => ['boolean'],
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->reset(['editingId', 'name', 'code', 'city', 'address', 'phone']);
        $this->is_active = true;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $branch = Branch::findOrFail($id);
        $this->editingId = $branch->id;
        $this->name = $branch->name;
        $this->code = $branch->code;
        $this->city = (string) $branch->city;
        $this->address = (string) $branch->address;
        $this->phone = (string) $branch->phone;
        $this->is_active = $branch->is_active;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function save(): void
    {
        $data = $this->validate();

        Branch::updateOrCreate(['id' => $this->editingId], $data);

        $this->showModal = false;
        $this->notify($this->editingId ? 'Branch updated.' : 'Branch created.');
    }

    public function delete(int $id): void
    {
        $branch = Branch::withCount('ledgers')->findOrFail($id);

        if ($branch->ledgers_count > 0) {
            $this->notify('Cannot delete a branch that already has ledgers. Deactivate it instead.', 'error');

            return;
        }

        $branch->delete();
        $this->notify('Branch deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function with(): array
    {
        return [
            'branches' => Branch::query()
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('code', 'like', "%{$this->search}%")
                    ->orWhere('city', 'like', "%{$this->search}%")))
                ->orderBy('name')
                ->paginate(10),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Branches</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto">Add Branch</flux:button>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" placeholder="Search branches…" icon="magnifying-glass" class="max-w-sm" />

    <flux:table :paginate="$branches">
        <flux:table.columns>
            <flux:table.column>Name</flux:table.column>
            <flux:table.column>Code</flux:table.column>
            <flux:table.column>City</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($branches as $branch)
                <flux:table.row wire:key="branch-{{ $branch->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $branch->name }}</flux:table.cell>
                    <flux:table.cell>{{ $branch->code }}</flux:table.cell>
                    <flux:table.cell>{{ $branch->city ?: '—' }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="$branch->is_active ? 'lime' : 'zinc'" size="sm">{{ $branch->is_active ? 'Active' : 'Inactive' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $branch->id }})" aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $branch->id }})" wire:confirm="Delete this branch?" aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center text-zinc-500">No branches found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-lg">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit Branch' : 'Add Branch' }}</flux:heading>

            <flux:field>
                <flux:label>Name</flux:label>
                <flux:input wire:model="name" />
                <flux:error name="name" />
            </flux:field>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Code</flux:label>
                    <flux:input wire:model="code" />
                    <flux:error name="code" />
                </flux:field>
                <flux:field>
                    <flux:label>City</flux:label>
                    <flux:input wire:model="city" />
                    <flux:error name="city" />
                </flux:field>
            </div>

            <flux:field>
                <flux:label>Address</flux:label>
                <flux:input wire:model="address" />
                <flux:error name="address" />
            </flux:field>

            <flux:field>
                <flux:label>Phone</flux:label>
                <flux:input wire:model="phone" />
                <flux:error name="phone" />
            </flux:field>

            <flux:switch wire:model="is_active" label="Active" />

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeModal" type="button">Cancel</flux:button>
                <flux:button variant="primary" type="submit">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
