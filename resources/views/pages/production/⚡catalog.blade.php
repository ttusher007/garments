<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Color;
use App\Models\Department;
use App\Models\Size;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Departments, Sizes & Colors')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts;

    public string $newDepartment = '';
    public string $newColor = '';
    public string $newSizeCode = '';
    public string $newSizeName = '';

    public function mount(): void
    {
        $this->authorizePage('catalog.manage');
    }

    public function addDepartment(): void
    {
        $this->validate(['newDepartment' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')]], [], ['newDepartment' => 'department']);
        Department::create(['name' => trim($this->newDepartment), 'is_active' => true]);
        $this->newDepartment = '';
        $this->notify('Department added.');
    }

    public function addSize(): void
    {
        $this->validate([
            'newSizeCode' => ['required', 'string', 'max:20', Rule::unique('sizes', 'code')],
            'newSizeName' => ['required', 'string', 'max:255'],
        ], [], ['newSizeCode' => 'size code', 'newSizeName' => 'size name']);

        Size::create([
            'code' => strtoupper(trim($this->newSizeCode)),
            'name' => trim($this->newSizeName),
            'sort_order' => ((int) Size::max('sort_order')) + 10,
            'is_active' => true,
        ]);
        $this->reset(['newSizeCode', 'newSizeName']);
        $this->notify('Size added.');
    }

    public function addColor(): void
    {
        $this->validate(['newColor' => ['required', 'string', 'max:255', Rule::unique('colors', 'name')]], [], ['newColor' => 'color']);
        Color::create(['name' => trim($this->newColor), 'is_active' => true]);
        $this->newColor = '';
        $this->notify('Color added.');
    }

    public function toggleDepartment(int $id): void
    {
        $row = Department::findOrFail($id);
        $row->update(['is_active' => ! $row->is_active]);
    }

    public function toggleSize(int $id): void
    {
        $row = Size::findOrFail($id);
        $row->update(['is_active' => ! $row->is_active]);
    }

    public function toggleColor(int $id): void
    {
        $row = Color::findOrFail($id);
        $row->update(['is_active' => ! $row->is_active]);
    }

    public function deleteDepartment(int $id): void
    {
        $row = Department::withCount('styles')->findOrFail($id);
        if ($row->styles_count > 0) {
            $this->notify('This department is used by styles. Deactivate it instead.', 'error');

            return;
        }
        $row->delete();
        $this->notify('Department deleted.');
    }

    public function deleteSize(int $id): void
    {
        Size::findOrFail($id)->delete();
        $this->notify('Size deleted.');
    }

    public function deleteColor(int $id): void
    {
        Color::findOrFail($id)->delete();
        $this->notify('Color deleted.');
    }

    public function with(): array
    {
        return [
            'departments' => Department::orderBy('name')->get(),
            'sizes' => Size::ordered()->get(),
            'colors' => Color::orderBy('name')->get(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Departments, Sizes &amp; Colors</flux:heading>
        <flux:subheading>Catalog masters used by styles and future size/color breakdowns. Names are unique.</flux:subheading>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">Departments</flux:heading>
            <form wire:submit="addDepartment" class="flex gap-2">
                <flux:input wire:model="newDepartment" placeholder="e.g. Mens, Womens, Kids…" size="sm" />
                <flux:button type="submit" variant="primary" size="sm" icon="plus" aria-label="Add department" />
            </form>
            <flux:error name="newDepartment" />
            <div class="flex flex-col divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($departments as $d)
                    <div class="flex items-center justify-between gap-2 py-2 text-sm" wire:key="dept-{{ $d->id }}">
                        <span class="{{ $d->is_active ? 'font-medium text-zinc-800 dark:text-white' : 'text-zinc-400 line-through' }}">{{ $d->name }}</span>
                        <span class="flex gap-1">
                            <flux:button size="sm" variant="ghost" :icon="$d->is_active ? 'eye-slash' : 'eye'" wire:click="toggleDepartment({{ $d->id }})" aria-label="Toggle" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteDepartment({{ $d->id }})" wire:confirm="Delete this department?" aria-label="Delete" />
                        </span>
                    </div>
                @empty
                    <flux:text class="py-2 text-sm text-zinc-500">No departments yet.</flux:text>
                @endforelse
            </div>
        </flux:card>

        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">Sizes</flux:heading>
            <form wire:submit="addSize" class="flex gap-2">
                <flux:input wire:model="newSizeCode" placeholder="Code (M)" size="sm" class="w-24" />
                <flux:input wire:model="newSizeName" placeholder="Name (Medium)" size="sm" />
                <flux:button type="submit" variant="primary" size="sm" icon="plus" aria-label="Add size" />
            </form>
            <flux:error name="newSizeCode" />
            <flux:error name="newSizeName" />
            <div class="flex flex-col divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($sizes as $s)
                    <div class="flex items-center justify-between gap-2 py-2 text-sm" wire:key="size-{{ $s->id }}">
                        <span class="{{ $s->is_active ? '' : 'text-zinc-400 line-through' }}">
                            <span class="font-semibold text-zinc-800 dark:text-white">{{ $s->code }}</span>
                            <span class="text-zinc-500">— {{ $s->name }}</span>
                        </span>
                        <span class="flex gap-1">
                            <flux:button size="sm" variant="ghost" :icon="$s->is_active ? 'eye-slash' : 'eye'" wire:click="toggleSize({{ $s->id }})" aria-label="Toggle" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteSize({{ $s->id }})" wire:confirm="Delete this size?" aria-label="Delete" />
                        </span>
                    </div>
                @empty
                    <flux:text class="py-2 text-sm text-zinc-500">No sizes yet.</flux:text>
                @endforelse
            </div>
        </flux:card>

        <flux:card class="flex flex-col gap-4">
            <flux:heading size="sm">Colors</flux:heading>
            <form wire:submit="addColor" class="flex gap-2">
                <flux:input wire:model="newColor" placeholder="e.g. Red, Navy Blue…" size="sm" />
                <flux:button type="submit" variant="primary" size="sm" icon="plus" aria-label="Add color" />
            </form>
            <flux:error name="newColor" />
            <div class="flex flex-col divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($colors as $c)
                    <div class="flex items-center justify-between gap-2 py-2 text-sm" wire:key="color-{{ $c->id }}">
                        <span class="{{ $c->is_active ? 'font-medium text-zinc-800 dark:text-white' : 'text-zinc-400 line-through' }}">{{ $c->name }}</span>
                        <span class="flex gap-1">
                            <flux:button size="sm" variant="ghost" :icon="$c->is_active ? 'eye-slash' : 'eye'" wire:click="toggleColor({{ $c->id }})" aria-label="Toggle" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteColor({{ $c->id }})" wire:confirm="Delete this color?" aria-label="Delete" />
                        </span>
                    </div>
                @empty
                    <flux:text class="py-2 text-sm text-zinc-500">No colors yet.</flux:text>
                @endforelse
            </div>
        </flux:card>
    </div>
</div>
