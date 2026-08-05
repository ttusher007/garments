<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Models\MasterGroup;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Master Groups')] class extends Component {
    use AuthorizesAccess;

    public function mount(): void
    {
        $this->authorizePage('master-groups.view');
    }

    public function with(): array
    {
        return [
            'groups' => MasterGroup::withCount('accountGroups')->orderBy('sort_order')->get(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Master Groups</flux:heading>
        <flux:subheading>Read-only core classification that drives the Profit &amp; Loss and Balance Sheet.</flux:subheading>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Name</flux:table.column>
            <flux:table.column>Code</flux:table.column>
            <flux:table.column>Nature</flux:table.column>
            <flux:table.column>P&amp;L Section</flux:table.column>
            <flux:table.column>Account Groups</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($groups as $group)
                <flux:table.row wire:key="mg-{{ $group->id }}">
                    <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $group->name }}</flux:table.cell>
                    <flux:table.cell>{{ $group->code }}</flux:table.cell>
                    <flux:table.cell class="capitalize">{{ $group->nature }}</flux:table.cell>
                    <flux:table.cell class="capitalize">{{ $group->pl_section ?: '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $group->account_groups_count }}</flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
</div>
