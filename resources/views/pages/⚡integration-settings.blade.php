<?php

use App\Livewire\Concerns\AuthorizesAccess;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AccountGroup;
use App\Models\Branch;
use App\Models\Ledger;
use App\Models\Setting;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Integration Settings')] class extends Component {
    use AuthorizesAccess, InteractsWithToasts;

    public bool $auto_post = false;
    public ?int $branch_id = null;
    public ?int $purchases_ledger_id = null;
    public ?int $sales_ledger_id = null;

    public function mount(): void
    {
        $this->authorizePage('integration.settings');

        $this->auto_post = Setting::get('integration.auto_post') === '1';
        $this->branch_id = ((int) Setting::get('integration.branch_id')) ?: null;
        $this->purchases_ledger_id = ((int) Setting::get('integration.purchases_ledger_id')) ?: null;
        $this->sales_ledger_id = ((int) Setting::get('integration.sales_ledger_id')) ?: null;

        if (! $this->branch_id) {
            $this->branch_id = Branch::active()->orderBy('id')->value('id');
        }
        $this->suggestLedgers();
    }

    public function updatedBranchId(): void
    {
        $this->purchases_ledger_id = null;
        $this->sales_ledger_id = null;
        $this->suggestLedgers();
    }

    /** Default to the branch's system Purchases / Sales ledgers when nothing is chosen. */
    private function suggestLedgers(): void
    {
        if (! $this->branch_id) {
            return;
        }

        $this->purchases_ledger_id ??= $this->systemLedgerId('AG-PURCHASES');
        $this->sales_ledger_id ??= $this->systemLedgerId('AG-SALES');
    }

    private function systemLedgerId(string $groupCode): ?int
    {
        $groupId = AccountGroup::where('code', $groupCode)->value('id');

        return $groupId
            ? Ledger::where('branch_id', $this->branch_id)->where('account_group_id', $groupId)->value('id')
            : null;
    }

    public function save(): void
    {
        $this->validate([
            'branch_id' => ['required_if_accepted:auto_post', 'nullable', 'integer'],
            'purchases_ledger_id' => ['required_if_accepted:auto_post', 'nullable', 'integer'],
            'sales_ledger_id' => ['required_if_accepted:auto_post', 'nullable', 'integer'],
        ], [
            'required_if_accepted' => 'Required when auto-posting is enabled.',
        ]);

        if ($this->purchases_ledger_id && ! Ledger::where('id', $this->purchases_ledger_id)->where('branch_id', $this->branch_id)->exists()) {
            $this->addError('purchases_ledger_id', 'The ledger must belong to the selected branch.');

            return;
        }
        if ($this->sales_ledger_id && ! Ledger::where('id', $this->sales_ledger_id)->where('branch_id', $this->branch_id)->exists()) {
            $this->addError('sales_ledger_id', 'The ledger must belong to the selected branch.');

            return;
        }

        Setting::set('integration.auto_post', $this->auto_post ? '1' : '0');
        Setting::set('integration.branch_id', $this->branch_id ? (string) $this->branch_id : null);
        Setting::set('integration.purchases_ledger_id', $this->purchases_ledger_id ? (string) $this->purchases_ledger_id : null);
        Setting::set('integration.sales_ledger_id', $this->sales_ledger_id ? (string) $this->sales_ledger_id : null);

        $this->notify('Integration settings saved.');
    }

    public function with(): array
    {
        return [
            'branches' => Branch::active()->orderBy('name')->get(['id', 'name']),
            'ledgers' => $this->branch_id
                ? Ledger::with('accountGroup')->where('branch_id', $this->branch_id)->where('is_active', true)->orderBy('name')->get()
                : collect(),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Integration Settings</flux:heading>
        <flux:subheading>Auto-post accounting vouchers from stock receipts (against POs) and delivery challans.</flux:subheading>
    </div>

    <form wire:submit="save" class="flex max-w-2xl flex-col gap-6">
        <flux:card class="flex flex-col gap-4">
            <flux:switch wire:model.live="auto_post" label="Auto-post vouchers" description="PO receipts post Dr Purchases / Cr Supplier. Challans post Dr Buyer / Cr Sales (needs the order's US$ rate). Supplier & buyer party ledgers are created automatically." />

            <flux:field>
                <flux:label>Accounting Branch</flux:label>
                <flux:select wire:model.live="branch_id">
                    <flux:select.option value="">Select branch…</flux:select.option>
                    @foreach ($branches as $b)
                        <flux:select.option value="{{ $b->id }}">{{ $b->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="branch_id" />
            </flux:field>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Purchases Ledger (Dr on receipt)</flux:label>
                    <flux:select wire:model="purchases_ledger_id">
                        <flux:select.option value="">Select ledger…</flux:select.option>
                        @foreach ($ledgers as $l)
                            <flux:select.option value="{{ $l->id }}">{{ $l->name }} ({{ $l->accountGroup->name }})</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="purchases_ledger_id" />
                </flux:field>
                <flux:field>
                    <flux:label>Sales Ledger (Cr on challan)</flux:label>
                    <flux:select wire:model="sales_ledger_id">
                        <flux:select.option value="">Select ledger…</flux:select.option>
                        @foreach ($ledgers as $l)
                            <flux:select.option value="{{ $l->id }}">{{ $l->name }} ({{ $l->accountGroup->name }})</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="sales_ledger_id" />
                </flux:field>
            </div>
        </flux:card>

        <flux:card class="flex flex-col gap-2 text-sm text-zinc-600 dark:text-zinc-300">
            <flux:heading size="sm">How it works</flux:heading>
            <p>• Receiving stock <span class="font-medium">against a PO</span> posts one voucher per receipt line: Dr Purchases, Cr the supplier's ledger (created under Sundry Creditors automatically). Record supplier payments as normal Payment vouchers against that ledger.</p>
            <p>• Saving a delivery challan posts: Dr the buyer's ledger (Sundry Debtors), Cr Sales — in Taka at the order's US$ rate. Record buyer payments as Receipt vouchers.</p>
            <p>• Editing or deleting the source document updates or removes its voucher. Auto vouchers cannot be edited by hand.</p>
            <p>• Direct receipts without a PO, and challans on orders without a US$ rate, are not posted.</p>
        </flux:card>

        <flux:button type="submit" variant="primary" class="self-start">Save Settings</flux:button>
    </form>
</div>
