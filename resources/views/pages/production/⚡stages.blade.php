<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\ProductionStage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Process Stages')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public bool $showModal = false;
    public ?int $editingId = null;

    public string $name = '';
    public ?int $sort_order = null;
    public bool $applies_to_own = true;
    public bool $applies_to_sewing_sub = false;
    public bool $applies_to_complete_sub = false;
    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorizePage('production-stages.manage');
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('production_stages', 'name')->ignore($this->editingId)],
            'sort_order' => ['required', 'integer', 'min:1', 'max:65000'],
            'applies_to_own' => ['boolean'],
            'applies_to_sewing_sub' => ['boolean'],
            'applies_to_complete_sub' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    public function create(): void
    {
        $this->reset(['editingId', 'name']);
        $this->sort_order = ((int) ProductionStage::max('sort_order')) + 10;
        $this->applies_to_own = true;
        $this->applies_to_sewing_sub = false;
        $this->applies_to_complete_sub = false;
        $this->is_active = true;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $stage = ProductionStage::findOrFail($id);
        $this->editingId = $stage->id;
        $this->name = $stage->name;
        $this->sort_order = $stage->sort_order;
        $this->applies_to_own = $stage->applies_to_own;
        $this->applies_to_sewing_sub = $stage->applies_to_sewing_sub;
        $this->applies_to_complete_sub = $stage->applies_to_complete_sub;
        $this->is_active = $stage->is_active;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function save(): void
    {
        $data = $this->validate();

        if (! $data['applies_to_own'] && ! $data['applies_to_sewing_sub'] && ! $data['applies_to_complete_sub']) {
            $this->addError('applies_to_own', 'A stage must apply to at least one order type.');

            return;
        }

        ProductionStage::updateOrCreate(['id' => $this->editingId], $data);

        $this->showModal = false;
        $this->notify($this->editingId ? 'Stage updated.' : 'Stage created.');
    }

    public function delete(int $id): void
    {
        $stage = ProductionStage::withCount('entries')->findOrFail($id);

        if ($stage->entries_count > 0) {
            $this->notify('Cannot delete a stage that already has production entries. Deactivate it instead.', 'error');

            return;
        }

        $stage->delete();
        $this->notify('Stage deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function with(): array
    {
        return [
            'stages' => ProductionStage::ordered()->paginate(15),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Process Stages</flux:heading>
            <flux:subheading>The production flow, in order. Each stage applies to one or more order types.</flux:subheading>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto">Add Stage</flux:button>
    </div>

    <flux:table :paginate="$stages">
        <flux:table.columns>
            <flux:table.column>Order</flux:table.column>
            <flux:table.column>Stage</flux:table.column>
            <flux:table.column>Applies To</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($stages as $stage)
                <flux:table.row wire:key="stage-{{ $stage->id }}">
                    <flux:table.cell>{{ $stage->sort_order }}</flux:table.cell>
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $stage->name }}</flux:table.cell>
                    <flux:table.cell>
                        <div class="flex flex-wrap gap-1">
                            @if ($stage->applies_to_own) <flux:badge color="blue" size="sm">Own</flux:badge> @endif
                            @if ($stage->applies_to_sewing_sub) <flux:badge color="amber" size="sm">Sewing Sub</flux:badge> @endif
                            @if ($stage->applies_to_complete_sub) <flux:badge color="purple" size="sm">Complete Sub</flux:badge> @endif
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="$stage->is_active ? 'lime' : 'zinc'" size="sm">{{ $stage->is_active ? 'Active' : 'Inactive' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $stage->id }})" aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $stage->id }})" wire:confirm="Delete this stage?" aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center text-zinc-500">No stages defined.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-lg">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit Stage' : 'Add Stage' }}</flux:heading>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Stage Name</flux:label>
                    <flux:input wire:model="name" placeholder="e.g. Embroidery" />
                    <flux:error name="name" />
                </flux:field>
                <flux:field>
                    <flux:label>Sort Order</flux:label>
                    <flux:input type="number" wire:model="sort_order" />
                    <flux:error name="sort_order" />
                </flux:field>
            </div>

            <flux:fieldset>
                <flux:legend>Applies to</flux:legend>
                <div class="flex flex-col gap-2">
                    <flux:checkbox wire:model="applies_to_own" label="Own Production" />
                    <flux:checkbox wire:model="applies_to_sewing_sub" label="Sewing Subcontract" />
                    <flux:checkbox wire:model="applies_to_complete_sub" label="Complete Subcontract" />
                </div>
                <flux:error name="applies_to_own" />
            </flux:fieldset>

            <flux:switch wire:model="is_active" label="Active" />

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeModal" type="button">Cancel</flux:button>
                <flux:button variant="primary" type="submit">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
