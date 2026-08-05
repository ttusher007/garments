<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Buyer;
use App\Models\Department;
use App\Models\Style;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Styles')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public string $search = '';
    public ?int $departmentFilter = null;
    public bool $showModal = false;
    public ?int $editingId = null;

    public ?int $buyer_id = null;
    public ?int $department_id = null;
    public string $style_no = '';
    public string $name = '';
    public string $description = '';
    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorizePage('styles.manage');
    }

    protected function rules(): array
    {
        return [
            'buyer_id' => ['nullable', 'integer', Rule::exists('buyers', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'style_no' => ['required', 'string', 'max:100', Rule::unique('styles', 'style_no')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedDepartmentFilter(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->reset(['editingId', 'buyer_id', 'department_id', 'style_no', 'name', 'description']);
        $this->is_active = true;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $style = Style::findOrFail($id);
        $this->editingId = $style->id;
        $this->buyer_id = $style->buyer_id;
        $this->department_id = $style->department_id;
        $this->style_no = $style->style_no;
        $this->name = $style->name;
        $this->description = (string) $style->description;
        $this->is_active = $style->is_active;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function save(): void
    {
        $data = $this->validate();
        $data['buyer_id'] = $data['buyer_id'] ?: null;
        $data['department_id'] = $data['department_id'] ?: null;

        Style::updateOrCreate(['id' => $this->editingId], $data);

        $this->showModal = false;
        $this->notify($this->editingId ? 'Style updated.' : 'Style created.');
    }

    public function delete(int $id): void
    {
        $style = Style::withCount('orderItems')->findOrFail($id);

        if ($style->order_items_count > 0) {
            $this->notify('Cannot delete a style that is used on orders. Deactivate it instead.', 'error');

            return;
        }

        $style->delete();
        $this->notify('Style deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function with(): array
    {
        return [
            'styles' => Style::query()
                ->with(['buyer', 'department'])
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('style_no', 'like', "%{$this->search}%")
                    ->orWhere('name', 'like', "%{$this->search}%")
                    ->orWhereHas('buyer', fn ($b) => $b->where('name', 'like', "%{$this->search}%"))))
                ->when($this->departmentFilter, fn ($q, $v) => $q->where('department_id', $v))
                ->orderBy('style_no')
                ->paginate(10),
            'buyers' => Buyer::active()->orderBy('name')->get(['id', 'name']),
            'departments' => Department::active()->orderBy('name')->get(['id', 'name']),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Styles</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto">Add Style</flux:button>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:input wire:model.live.debounce.300ms="search" placeholder="Search styles…" icon="magnifying-glass" class="max-w-sm" />
        <flux:select wire:model.live="departmentFilter" class="max-w-48">
            <flux:select.option value="">All departments</flux:select.option>
            @foreach ($departments as $d)
                <flux:select.option value="{{ $d->id }}">{{ $d->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$styles">
        <flux:table.columns>
            <flux:table.column>Style #</flux:table.column>
            <flux:table.column>Item Name</flux:table.column>
            <flux:table.column>Department</flux:table.column>
            <flux:table.column>Buyer</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($styles as $style)
                <flux:table.row wire:key="style-{{ $style->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $style->style_no }}</flux:table.cell>
                    <flux:table.cell>{{ $style->name }}</flux:table.cell>
                    <flux:table.cell>{{ $style->department?->name ?: '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $style->buyer?->name ?: 'Own Brand' }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="$style->is_active ? 'lime' : 'zinc'" size="sm">{{ $style->is_active ? 'Active' : 'Inactive' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $style->id }})" aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $style->id }})" wire:confirm="Delete this style?" aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center text-zinc-500">No styles found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-lg">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit Style' : 'Add Style' }}</flux:heading>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Style #</flux:label>
                    <flux:input wire:model="style_no" />
                    <flux:error name="style_no" />
                </flux:field>
                <flux:field>
                    <flux:label>Buyer</flux:label>
                    <flux:select wire:model="buyer_id">
                        <flux:select.option value="">— Own Brand / None —</flux:select.option>
                        @foreach ($buyers as $b)
                            <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="buyer_id" />
                </flux:field>
            </div>

            <flux:field>
                <flux:label>Department</flux:label>
                <flux:select wire:model="department_id">
                    <flux:select.option value="">— None —</flux:select.option>
                    @foreach ($departments as $d)
                        <flux:select.option value="{{ $d->id }}">{{ $d->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="department_id" />
            </flux:field>

            <flux:field>
                <flux:label>Item Name</flux:label>
                <flux:input wire:model="name" placeholder="e.g. Men's Joggers" />
                <flux:error name="name" />
            </flux:field>

            <flux:field>
                <flux:label>Description</flux:label>
                <flux:input wire:model="description" />
                <flux:error name="description" />
            </flux:field>

            <flux:switch wire:model="is_active" label="Active" />

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeModal" type="button">Cancel</flux:button>
                <flux:button variant="primary" type="submit">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
