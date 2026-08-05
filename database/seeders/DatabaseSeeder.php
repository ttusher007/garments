<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedAcl();
        $this->seedBranches();
        $this->call(AccountingSeeder::class);
        $this->call(ProductionSeeder::class);
    }

    private function seedAcl(): void
    {
        $catalogue = [
            'Accounts' => [
                'master-groups.view' => 'View master groups',
                'account-groups.manage' => 'Manage account groups',
                'ledgers.manage' => 'Manage ledgers',
                'journals.manage' => 'Create & edit journal vouchers (Receipt, Payment, Contra, Journal)',
                'accounts.reports' => 'View accounting reports (Ledger, P&L, Balance Sheet, Day Book, Trial Balance)',
            ],
            'Production' => [
                'buyers.manage' => 'Manage buyers',
                'styles.manage' => 'Manage styles',
                'production-units.manage' => 'Manage production units & subcontract factories',
                'production-stages.manage' => 'Manage production process stages',
                'sales-orders.manage' => 'Manage sales orders',
                'production.entry' => 'Enter daily production',
                'production.reports' => 'View production reports (Progress, WIP, dashboard widgets)',
                'delivery-challans.manage' => 'Create & edit delivery challans (shipments)',
                'order-costing.reports' => 'View order costing & profitability (sensitive margins)',
                'catalog.manage' => 'Manage departments, sizes & colors',
                'export-docs.manage' => 'Manage LCs & commercial invoices (export documents)',
            ],
            'Procurement & Inventory' => [
                'suppliers.manage' => 'Manage suppliers',
                'inventory-items.manage' => 'Manage inventory items (yarn, fabric, accessories)',
                'purchase-orders.manage' => 'Create & edit purchase orders to suppliers',
                'inventory.entry' => 'Receive, issue & adjust raw-material stock',
                'inventory.reports' => 'View stock, movement & finished-goods reports',
            ],
            'Administration' => [
                'branches.manage' => 'Manage branches',
                'users.manage' => 'Manage users',
                'roles.manage' => 'Manage roles & permissions',
                'integration.settings' => 'Configure accounting auto-posting',
            ],
        ];

        foreach ($catalogue as $group => $perms) {
            foreach ($perms as $name => $description) {
                Permission::updateOrCreate(['name' => $name], ['description' => $description, 'group' => $group]);
            }
        }

        $superAdmin = Role::updateOrCreate(['name' => 'Super Admin'], ['description' => 'Full system access', 'is_super' => true]);

        $accountant = Role::updateOrCreate(['name' => 'Accountant'], ['description' => 'Manages the chart of accounts, vouchers and reports', 'is_super' => false]);
        $accountant->permissions()->sync(Permission::whereIn('name', [
            'master-groups.view', 'account-groups.manage', 'ledgers.manage', 'journals.manage', 'accounts.reports',
        ])->pluck('id'));

        $operator = Role::updateOrCreate(['name' => 'Production Operator'], ['description' => 'Enters daily production and views production reports', 'is_super' => false]);
        $operator->permissions()->sync(Permission::whereIn('name', [
            'production.entry', 'production.reports',
        ])->pluck('id'));

        $viewer = Role::updateOrCreate(['name' => 'Viewer'], ['description' => 'Read-only access to accounting reports', 'is_super' => false]);
        $viewer->permissions()->sync(Permission::whereIn('name', [
            'master-groups.view', 'accounts.reports',
        ])->pluck('id'));

        // The password is only set on first creation (from SEED_ADMIN_PASSWORD in .env, or a
        // random one shown once in the console) — re-seeding never overwrites a live password.
        $admin = User::where('email', 'ttusher007@gmail.com')->first();
        if (! $admin) {
            $password = env('SEED_ADMIN_PASSWORD');
            if (! $password) {
                $password = Str::password(16);
                $this->command?->warn("Generated admin password (save it now, it is not shown again): {$password}");
            }
            $admin = User::create([
                'email' => 'ttusher007@gmail.com',
                'name' => 'Admin',
                'password' => $password,
                'is_active' => true,
            ]);
        } else {
            $admin->update(['name' => 'Admin', 'is_active' => true]);
        }
        $admin->roles()->sync([$superAdmin->id]);
    }

    private function seedBranches(): void
    {
        $branch = Branch::updateOrCreate(
            ['code' => 'HO'],
            ['name' => 'Head Office', 'city' => null, 'is_active' => true],
        );

        User::where('email', 'ttusher007@gmail.com')->first()?->branches()->sync([$branch->id]);
    }
}
