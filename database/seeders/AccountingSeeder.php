<?php

namespace Database\Seeders;

use App\Models\AccountGroup;
use App\Models\Branch;
use App\Models\Ledger;
use App\Models\MasterGroup;
use Illuminate\Database\Seeder;

class AccountingSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedMasterGroups();
        $this->seedAccountGroups();
        $this->seedBranchLedgers();
    }

    private function seedMasterGroups(): void
    {
        // Read-only core classification (international double-entry).
        $groups = [
            ['CAPITAL', 'Capital Account', 'equity', null, 10],
            ['LOANS', 'Loans (Liability)', 'liability', null, 20],
            ['CURR-LIAB', 'Current Liabilities', 'liability', null, 30],
            ['FIXED-ASSET', 'Fixed Assets', 'asset', null, 40],
            ['INVESTMENT', 'Investments', 'asset', null, 50],
            ['CURR-ASSET', 'Current Assets', 'asset', null, 60],
            ['SALES', 'Sales Account', 'income', 'trading', 70],
            ['PURCHASE', 'Purchase Account', 'expense', 'trading', 80],
            ['DIRECT-EXP', 'Direct Expenses', 'expense', 'trading', 90],
            ['DIRECT-INC', 'Direct Incomes', 'income', 'trading', 100],
            ['INDIRECT-INC', 'Indirect Incomes', 'income', 'operating', 110],
            ['INDIRECT-EXP', 'Indirect Expenses', 'expense', 'operating', 120],
        ];

        foreach ($groups as [$code, $name, $nature, $section, $sort]) {
            MasterGroup::updateOrCreate(['code' => $code], [
                'name' => $name, 'nature' => $nature, 'pl_section' => $section, 'sort_order' => $sort,
            ]);
        }
    }

    private function seedAccountGroups(): void
    {
        $mg = MasterGroup::pluck('id', 'code');

        // [code, name, master_code, party_type, is_system, sort]
        $groups = [
            ['AG-CAPITAL', 'Capital Account', 'CAPITAL', null, true, 10],
            ['AG-DRAWINGS', 'Drawings', 'CAPITAL', null, false, 20],
            ['AG-SECURED-LOAN', 'Secured Loans', 'LOANS', null, false, 10],
            ['AG-UNSECURED-LOAN', 'Unsecured Loans', 'LOANS', null, false, 20],
            ['AG-SUNDRY-CREDITORS', 'Sundry Creditors', 'CURR-LIAB', 'creditor', true, 10],
            ['AG-CURRENT-LIABILITIES', 'Current Liabilities', 'CURR-LIAB', null, false, 10],
            ['AG-DUTIES-TAXES', 'Duties & Taxes', 'CURR-LIAB', null, false, 20],
            ['AG-PROVISIONS', 'Provisions', 'CURR-LIAB', null, false, 30],
            ['AG-FURNITURE', 'Furniture & Fixtures', 'FIXED-ASSET', null, false, 10],
            ['AG-EQUIPMENT', 'Office Equipment & Machinery', 'FIXED-ASSET', null, false, 20],
            ['AG-CASH', 'Cash-in-Hand', 'CURR-ASSET', null, true, 10],
            ['AG-BANK', 'Bank Accounts', 'CURR-ASSET', null, true, 20],
            ['AG-SUNDRY-DEBTORS', 'Sundry Debtors', 'CURR-ASSET', 'debtor', true, 30],
            ['AG-STOCK', 'Stock-in-Hand', 'CURR-ASSET', null, false, 40],
            ['AG-ADVANCES', 'Loans & Advances (Asset)', 'CURR-ASSET', null, false, 50],
            ['AG-INTERBRANCH', 'Inter-Branch Account', 'CURR-ASSET', null, true, 60],
            ['AG-CURRENT-ASSET', 'Other Current Assets', 'CURR-ASSET', null, false, 70],
            ['AG-SALES', 'Sales', 'SALES', null, true, 10],
            ['AG-PURCHASES', 'Purchases', 'PURCHASE', null, true, 10],
            ['AG-DIRECT-EXP', 'Direct Expenses', 'DIRECT-EXP', null, false, 10],
            ['AG-INDIRECT-INC', 'Indirect Incomes', 'INDIRECT-INC', null, false, 10],
            ['AG-SALARIES', 'Salaries & Wages', 'INDIRECT-EXP', null, false, 10],
            ['AG-RENT', 'Rent', 'INDIRECT-EXP', null, false, 20],
            ['AG-UTILITIES', 'Utilities', 'INDIRECT-EXP', null, false, 30],
            ['AG-OFFICE-EXP', 'Office & Admin Expenses', 'INDIRECT-EXP', null, false, 40],
        ];

        foreach ($groups as [$code, $name, $masterCode, $party, $isSystem, $sort]) {
            AccountGroup::updateOrCreate(['code' => $code], [
                'master_group_id' => $mg[$masterCode],
                'name' => $name,
                'party_type' => $party,
                'is_system' => $isSystem,
                'sort_order' => $sort,
            ]);
        }
    }

    private function seedBranchLedgers(): void
    {
        $ag = AccountGroup::pluck('id', 'code');

        foreach (Branch::all() as $branch) {
            $this->ledger($branch->id, $ag['AG-CASH'], 'Cash in Hand', 0, 'dr', true);
            $this->ledger($branch->id, $ag['AG-BANK'], 'Bank Account', 0, 'dr', true);
            $this->ledger($branch->id, $ag['AG-CAPITAL'], "Owner's Capital — {$branch->name}", 0, 'cr', false);
            $this->ledger($branch->id, $ag['AG-PURCHASES'], 'Purchases', 0, 'dr', true);
            $this->ledger($branch->id, $ag['AG-SALES'], 'Sales', 0, 'cr', true);
            $this->ledger($branch->id, $ag['AG-SALARIES'], 'Salary Expenses', 0, 'dr', false);
            $this->ledger($branch->id, $ag['AG-RENT'], 'Rent Expenses', 0, 'dr', false);
            $this->ledger($branch->id, $ag['AG-OFFICE-EXP'], 'Office Expenses', 0, 'dr', false);
        }
    }

    private function ledger(int $branchId, int $groupId, string $name, float $opening, string $type, bool $system, array $extra = []): void
    {
        Ledger::updateOrCreate(
            ['branch_id' => $branchId, 'name' => $name],
            array_merge([
                'account_group_id' => $groupId,
                'opening_balance' => $opening,
                'opening_balance_type' => $type,
                'is_system' => $system,
                'is_active' => true,
            ], $extra),
        );
    }
}
