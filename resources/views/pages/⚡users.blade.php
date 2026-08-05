<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Users')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts, WithPagination;

    public string $search = '';
    public bool $showModal = false;
    public ?int $editingId = null;

    public string $name = '';
    public string $email = '';
    public string $password = '';
    public bool $is_active = true;
    /** @var array<int> */
    public array $selectedRoles = [];
    /** @var array<int> */
    public array $selectedBranches = [];

    public function mount(): void
    {
        $this->authorizePage('users.manage');
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingId)],
            // Password required when creating, optional (leave blank to keep) when editing.
            'password' => [$this->editingId ? 'nullable' : 'required', 'string', 'min:8'],
            'is_active' => ['boolean'],
            'selectedRoles' => ['array'],
            'selectedRoles.*' => ['exists:roles,id'],
            'selectedBranches' => ['array'],
            'selectedBranches.*' => ['exists:branches,id'],
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->reset(['editingId', 'name', 'email', 'password', 'selectedRoles', 'selectedBranches']);
        $this->is_active = true;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $user = User::with(['roles', 'branches'])->findOrFail($id);
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->is_active = $user->is_active;
        $this->selectedRoles = $user->roles->pluck('id')->all();
        $this->selectedBranches = $user->branches->pluck('id')->all();
        $this->resetValidation();
        $this->showModal = true;
    }

    public function save(): void
    {
        $data = $this->validate();

        $attributes = [
            'name' => $data['name'],
            'email' => $data['email'],
            'is_active' => $data['is_active'],
        ];
        if (! empty($data['password'])) {
            $attributes['password'] = $data['password']; // hashed via the model cast
        }

        $user = User::updateOrCreate(['id' => $this->editingId], $attributes);
        $user->roles()->sync($this->selectedRoles);
        $user->branches()->sync($this->selectedBranches);

        $this->showModal = false;
        $this->notify($this->editingId ? 'User updated.' : 'User created.');
    }

    public function delete(int $id): void
    {
        if ($id === auth()->id()) {
            $this->notify('You cannot delete your own account.', 'error');

            return;
        }

        User::findOrFail($id)->delete();
        $this->notify('User deleted.');
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function with(): array
    {
        return [
            'users' => User::query()
                ->with(['roles', 'branches'])
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%")))
                ->orderBy('name')
                ->paginate(10),
            'roles' => Role::orderBy('name')->get(),
            'branches' => Branch::orderBy('city')->orderBy('name')->get(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <flux:heading size="xl">Users</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto">Add User</flux:button>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" placeholder="Search users…" icon="magnifying-glass" class="max-w-sm" />

    <flux:table :paginate="$users">
        <flux:table.columns>
            <flux:table.column>Name</flux:table.column>
            <flux:table.column>Email</flux:table.column>
            <flux:table.column>Roles</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($users as $user)
                <flux:table.row wire:key="user-{{ $user->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $user->name }}</flux:table.cell>
                    <flux:table.cell>{{ $user->email }}</flux:table.cell>
                    <flux:table.cell>{{ $user->roles->pluck('name')->join(', ') ?: '—' }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge :color="$user->is_active ? 'lime' : 'zinc'" size="sm">{{ $user->is_active ? 'Active' : 'Inactive' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $user->id }})" aria-label="Edit" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $user->id }})" wire:confirm="Delete this user?" aria-label="Delete" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center text-zinc-500">No users found.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-lg">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'Edit User' : 'Add User' }}</flux:heading>

            <flux:field>
                <flux:label>Name</flux:label>
                <flux:input wire:model="name" />
                <flux:error name="name" />
            </flux:field>

            <flux:field>
                <flux:label>Email</flux:label>
                <flux:input type="email" wire:model="email" />
                <flux:error name="email" />
            </flux:field>

            <flux:field>
                <flux:label>Password {{ $editingId ? '(leave blank to keep current)' : '' }}</flux:label>
                <flux:input type="password" wire:model="password" viewable />
                <flux:error name="password" />
            </flux:field>

            <flux:field>
                <flux:label>Roles</flux:label>
                <div class="flex flex-col gap-2">
                    @foreach ($roles as $role)
                        <flux:checkbox wire:model="selectedRoles" value="{{ $role->id }}" label="{{ $role->name }}" />
                    @endforeach
                </div>
                <flux:error name="selectedRoles" />
            </flux:field>

            <flux:field>
                <flux:label>Branches</flux:label>
                <div class="flex flex-col gap-2">
                    @foreach ($branches as $branch)
                        <flux:checkbox wire:model="selectedBranches" value="{{ $branch->id }}" label="{{ $branch->name }}" />
                    @endforeach
                </div>
                <flux:error name="selectedBranches" />
            </flux:field>

            <flux:switch wire:model="is_active" label="Active" />

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeModal" type="button">Cancel</flux:button>
                <flux:button variant="primary" type="submit">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
