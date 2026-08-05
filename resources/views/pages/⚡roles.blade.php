<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Roles & Permissions')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts;

    public bool $showModal = false;
    public ?int $editingId = null;

    public string $name = '';
    public ?string $description = null;
    public bool $is_super = false;
    /** @var array<int> */
    public array $selectedPermissions = [];

    public function mount(): void
    {
        $this->authorizePage('roles.manage');
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_super' => ['boolean'],
            'selectedPermissions' => ['array'],
            'selectedPermissions.*' => ['exists:permissions,id'],
        ];
    }

    public function create(): void
    {
        $this->reset(['editingId', 'name', 'description', 'is_super', 'selectedPermissions']);
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $role = Role::with('permissions')->findOrFail($id);
        $this->editingId = $role->id;
        $this->name = $role->name;
        $this->description = $role->description;
        $this->is_super = $role->is_super;
        $this->selectedPermissions = $role->permissions->pluck('id')->all();
        $this->resetValidation();
        $this->showModal = true;
    }

    public function save(): void
    {
        $data = $this->validate();

        $role = Role::updateOrCreate(
            ['id' => $this->editingId],
            ['name' => $data['name'], 'description' => $data['description'], 'is_super' => $data['is_super']],
        );

        // Super roles get everything via the Gate::before bypass, so no explicit permissions needed.
        $role->permissions()->sync($this->is_super ? [] : $this->selectedPermissions);

        $this->showModal = false;
        $this->notify($this->editingId ? 'Role updated.' : 'Role created.');
    }

    public function delete(int $id): void
    {
        $role = Role::withCount('users')->findOrFail($id);

        if ($role->users_count > 0) {
            $this->notify('Cannot delete a role assigned to users.', 'error');

            return;
        }

        $role->delete();
        $this->notify('Role deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function with(): array
    {
        return [
            'roles' => Role::withCount(['permissions', 'users'])->orderBy('name')->get(),
            'permissionGroups' => Permission::orderBy('group')->orderBy('name')->get()->groupBy('group'),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Roles &amp; Permissions</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto">Add Role</flux:button>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Role</flux:table.column>
            <flux:table.column>Permissions</flux:table.column>
            <flux:table.column>Users</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($roles as $role)
                <flux:table.row wire:key="role-{{ $role->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">
                        {{ $role->name }}
                        @if ($role->is_super)
                            <flux:badge color="amber" size="sm" class="ml-2">Super Admin</flux:badge>
                        @endif
                        @if ($role->description)
                            <div class="text-xs font-normal text-zinc-500">{{ $role->description }}</div>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $role->is_super ? 'All' : $role->permissions_count }}</flux:table.cell>
                    <flux:table.cell>{{ $role->users_count }}</flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $role->id }})" aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $role->id }})" wire:confirm="Delete this role?" aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="text-center text-zinc-500">No roles found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-2xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit Role' : 'Add Role' }}</flux:heading>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Name</flux:label>
                    <flux:input wire:model="name" />
                    <flux:error name="name" />
                </flux:field>
                <flux:field>
                    <flux:label>Description</flux:label>
                    <flux:input wire:model="description" />
                    <flux:error name="description" />
                </flux:field>
            </div>

            <flux:switch wire:model.live="is_super" label="Super Admin (full access, bypasses permissions)" />

            @unless ($is_super)
                <div class="flex flex-col gap-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700 max-h-72 overflow-y-auto">
                    @forelse ($permissionGroups as $group => $permissions)
                        <div>
                            <flux:heading size="sm" class="mb-2">{{ $group ?? 'Other' }}</flux:heading>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                @foreach ($permissions as $permission)
                                    <flux:checkbox
                                        wire:model="selectedPermissions"
                                        value="{{ $permission->id }}"
                                        label="{{ $permission->description ?: $permission->name }}"
                                    />
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <flux:text class="text-zinc-500">No permissions defined yet.</flux:text>
                    @endforelse
                </div>
                <flux:error name="selectedPermissions" />
            @endunless

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeModal" type="button">Cancel</flux:button>
                <flux:button variant="primary" type="submit">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
