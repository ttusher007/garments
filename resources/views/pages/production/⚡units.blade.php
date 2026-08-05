<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\ProductionUnit;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Units & Factories')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public string $search = '';
    public bool $showModal = false;
    public ?int $editingId = null;

    public string $name = '';
    public string $code = '';
    public string $type = 'own';
    public string $address = '';
    public string $contact_person = '';
    public string $phone = '';
    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorizePage('production-units.manage');
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', Rule::unique('production_units', 'code')->ignore($this->editingId)],
            'type' => ['required', Rule::in(array_keys(ProductionUnit::TYPES))],
            'address' => ['nullable', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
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
        $this->reset(['editingId', 'name', 'code', 'address', 'contact_person', 'phone']);
        $this->type = 'own';
        $this->is_active = true;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $unit = ProductionUnit::findOrFail($id);
        $this->editingId = $unit->id;
        $this->name = $unit->name;
        $this->code = $unit->code;
        $this->type = $unit->type;
        $this->address = (string) $unit->address;
        $this->contact_person = (string) $unit->contact_person;
        $this->phone = (string) $unit->phone;
        $this->is_active = $unit->is_active;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function save(): void
    {
        $data = $this->validate();

        ProductionUnit::updateOrCreate(['id' => $this->editingId], $data);

        $this->showModal = false;
        $this->notify($this->editingId ? 'Unit updated.' : 'Unit created.');
    }

    public function delete(int $id): void
    {
        $unit = ProductionUnit::withCount('entries')->findOrFail($id);

        if ($unit->entries_count > 0) {
            $this->notify('Cannot delete a unit that already has production entries. Deactivate it instead.', 'error');

            return;
        }

        $unit->delete();
        $this->notify('Unit deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function with(): array
    {
        return [
            'units' => ProductionUnit::query()
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('code', 'like', "%{$this->search}%")))
                ->orderBy('type')
                ->orderBy('name')
                ->paginate(10),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Units &amp; Factories</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto">Add Unit</flux:button>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" placeholder="Search units…" icon="magnifying-glass" class="max-w-sm" />

    <flux:table :paginate="$units">
        <flux:table.columns>
            <flux:table.column>Name</flux:table.column>
            <flux:table.column>Code</flux:table.column>
            <flux:table.column>Type</flux:table.column>
            <flux:table.column>Address</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($units as $unit)
                <flux:table.row wire:key="unit-{{ $unit->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $unit->name }}</flux:table.cell>
                    <flux:table.cell>{{ $unit->code }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="$unit->type === 'own' ? 'blue' : 'amber'" size="sm">{{ $unit->typeLabel() }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>{{ $unit->address ?: '—' }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="$unit->is_active ? 'lime' : 'zinc'" size="sm">{{ $unit->is_active ? 'Active' : 'Inactive' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $unit->id }})" aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $unit->id }})" wire:confirm="Delete this unit?" aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center text-zinc-500">No units found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-lg">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit Unit' : 'Add Unit' }}</flux:heading>

            <flux:field>
                <flux:label>Name</flux:label>
                <flux:input wire:model="name" placeholder="e.g. Unit 1" />
                <flux:error name="name" />
            </flux:field>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Code</flux:label>
                    <flux:input wire:model="code" />
                    <flux:error name="code" />
                </flux:field>
                <flux:field>
                    <flux:label>Type</flux:label>
                    <flux:select wire:model="type">
                        @foreach (\App\Models\ProductionUnit::TYPES as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="type" />
                </flux:field>
            </div>

            <flux:field>
                <flux:label>Address</flux:label>
                <flux:input wire:model="address" />
                <flux:error name="address" />
            </flux:field>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Contact Person</flux:label>
                    <flux:input wire:model="contact_person" />
                    <flux:error name="contact_person" />
                </flux:field>
                <flux:field>
                    <flux:label>Phone</flux:label>
                    <flux:input wire:model="phone" />
                    <flux:error name="phone" />
                </flux:field>
            </div>

            <flux:switch wire:model="is_active" label="Active" />

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeModal" type="button">Cancel</flux:button>
                <flux:button variant="primary" type="submit">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
