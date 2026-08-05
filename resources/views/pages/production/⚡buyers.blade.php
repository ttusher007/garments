<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Buyer;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Buyers')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public string $search = '';
    public bool $showModal = false;
    public ?int $editingId = null;

    public string $name = '';
    public string $country = '';
    public string $contact_person = '';
    public string $phone = '';
    public string $email = '';
    public string $address = '';
    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorizePage('buyers.manage');
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('buyers', 'name')->ignore($this->editingId)],
            'country' => ['nullable', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->reset(['editingId', 'name', 'country', 'contact_person', 'phone', 'email', 'address']);
        $this->is_active = true;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $buyer = Buyer::findOrFail($id);
        $this->editingId = $buyer->id;
        $this->name = $buyer->name;
        $this->country = (string) $buyer->country;
        $this->contact_person = (string) $buyer->contact_person;
        $this->phone = (string) $buyer->phone;
        $this->email = (string) $buyer->email;
        $this->address = (string) $buyer->address;
        $this->is_active = $buyer->is_active;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function save(): void
    {
        $data = $this->validate();

        Buyer::updateOrCreate(['id' => $this->editingId], $data);

        $this->showModal = false;
        $this->notify($this->editingId ? 'Buyer updated.' : 'Buyer created.');
    }

    public function delete(int $id): void
    {
        $buyer = Buyer::withCount(['salesOrders', 'styles'])->findOrFail($id);

        if ($buyer->sales_orders_count > 0 || $buyer->styles_count > 0) {
            $this->notify('Cannot delete a buyer that already has orders or styles. Deactivate it instead.', 'error');

            return;
        }

        $buyer->delete();
        $this->notify('Buyer deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function with(): array
    {
        return [
            'buyers' => Buyer::query()
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('country', 'like', "%{$this->search}%")
                    ->orWhere('contact_person', 'like', "%{$this->search}%")))
                ->orderBy('name')
                ->paginate(10),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Buyers</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto">Add Buyer</flux:button>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" placeholder="Search buyers…" icon="magnifying-glass" class="max-w-sm" />

    <flux:table :paginate="$buyers">
        <flux:table.columns>
            <flux:table.column>Name</flux:table.column>
            <flux:table.column>Country</flux:table.column>
            <flux:table.column>Contact</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($buyers as $buyer)
                <flux:table.row wire:key="buyer-{{ $buyer->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $buyer->name }}</flux:table.cell>
                    <flux:table.cell>{{ $buyer->country ?: '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $buyer->contact_person ?: '—' }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="$buyer->is_active ? 'lime' : 'zinc'" size="sm">{{ $buyer->is_active ? 'Active' : 'Inactive' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $buyer->id }})" aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $buyer->id }})" wire:confirm="Delete this buyer?" aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center text-zinc-500">No buyers found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-lg">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit Buyer' : 'Add Buyer' }}</flux:heading>

            <flux:field>
                <flux:label>Name</flux:label>
                <flux:input wire:model="name" />
                <flux:error name="name" />
            </flux:field>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Country</flux:label>
                    <flux:input wire:model="country" />
                    <flux:error name="country" />
                </flux:field>
                <flux:field>
                    <flux:label>Contact Person</flux:label>
                    <flux:input wire:model="contact_person" />
                    <flux:error name="contact_person" />
                </flux:field>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Phone</flux:label>
                    <flux:input wire:model="phone" />
                    <flux:error name="phone" />
                </flux:field>
                <flux:field>
                    <flux:label>Email</flux:label>
                    <flux:input type="email" wire:model="email" />
                    <flux:error name="email" />
                </flux:field>
            </div>

            <flux:field>
                <flux:label>Address</flux:label>
                <flux:input wire:model="address" />
                <flux:error name="address" />
            </flux:field>

            <flux:switch wire:model="is_active" label="Active" />

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeModal" type="button">Cancel</flux:button>
                <flux:button variant="primary" type="submit">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
