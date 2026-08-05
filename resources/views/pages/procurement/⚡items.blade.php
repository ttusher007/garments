<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Item;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Inventory Items')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public string $search = '';
    public string $categoryFilter = '';
    public bool $showModal = false;
    public ?int $editingId = null;

    public string $name = '';
    public string $code = '';
    public string $category = 'accessories';
    public string $uom = 'pcs';
    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorizePage('inventory-items.manage');
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', Rule::unique('items', 'code')->ignore($this->editingId)],
            'category' => ['required', Rule::in(array_keys(Item::CATEGORIES))],
            'uom' => ['required', 'string', 'max:20'],
            'is_active' => ['boolean'],
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->reset(['editingId', 'name', 'code']);
        $this->category = 'accessories';
        $this->uom = 'pcs';
        $this->is_active = true;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $item = Item::findOrFail($id);
        $this->editingId = $item->id;
        $this->name = $item->name;
        $this->code = $item->code;
        $this->category = $item->category;
        $this->uom = $item->uom;
        $this->is_active = $item->is_active;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function save(): void
    {
        $data = $this->validate();

        Item::updateOrCreate(['id' => $this->editingId], $data);

        $this->showModal = false;
        $this->notify($this->editingId ? 'Item updated.' : 'Item created.');
    }

    public function delete(int $id): void
    {
        $item = Item::withCount(['transactions', 'purchaseOrderItems'])->findOrFail($id);

        if ($item->transactions_count > 0 || $item->purchase_order_items_count > 0) {
            $this->notify('Cannot delete an item with stock movements or PO lines. Deactivate it instead.', 'error');

            return;
        }

        $item->delete();
        $this->notify('Item deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function with(): array
    {
        return [
            'items' => Item::query()
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('code', 'like', "%{$this->search}%")))
                ->when($this->categoryFilter, fn ($q, $v) => $q->where('category', $v))
                ->orderBy('category')
                ->orderBy('name')
                ->paginate(10),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Inventory Items</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto">Add Item</flux:button>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:input wire:model.live.debounce.300ms="search" placeholder="Search items…" icon="magnifying-glass" class="max-w-sm" />
        <flux:select wire:model.live="categoryFilter" class="max-w-48">
            <flux:select.option value="">All categories</flux:select.option>
            @foreach (\App\Models\Item::CATEGORIES as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$items">
        <flux:table.columns>
            <flux:table.column>Code</flux:table.column>
            <flux:table.column>Name</flux:table.column>
            <flux:table.column>Category</flux:table.column>
            <flux:table.column>Unit</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($items as $item)
                <flux:table.row wire:key="item-{{ $item->id }}">
                    <flux:table.cell>{{ $item->code }}</flux:table.cell>
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $item->name }}</flux:table.cell>
                    <flux:table.cell><flux:badge color="zinc" size="sm">{{ $item->categoryLabel() }}</flux:badge></flux:table.cell>
                    <flux:table.cell>{{ $item->uom }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="$item->is_active ? 'lime' : 'zinc'" size="sm">{{ $item->is_active ? 'Active' : 'Inactive' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $item->id }})" aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $item->id }})" wire:confirm="Delete this item?" aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center text-zinc-500">No items found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-lg">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit Item' : 'Add Item' }}</flux:heading>

            <flux:field>
                <flux:label>Name</flux:label>
                <flux:input wire:model="name" placeholder="e.g. 30/1 Cotton Yarn, Main Label, Carton" />
                <flux:error name="name" />
            </flux:field>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <flux:field>
                    <flux:label>Code</flux:label>
                    <flux:input wire:model="code" />
                    <flux:error name="code" />
                </flux:field>
                <flux:field>
                    <flux:label>Category</flux:label>
                    <flux:select wire:model="category">
                        @foreach (\App\Models\Item::CATEGORIES as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="category" />
                </flux:field>
                <flux:field>
                    <flux:label>Unit (UoM)</flux:label>
                    <flux:input wire:model="uom" placeholder="kg, yds, pcs…" />
                    <flux:error name="uom" />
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
