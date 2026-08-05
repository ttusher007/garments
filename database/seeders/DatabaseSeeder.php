<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedAcl();
        $this->seedBranches();
        $this->call(AccountingSeeder::class);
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
            'Administration' => [
                'branches.manage' => 'Manage branches',
                'users.manage' => 'Manage users',
                'roles.manage' => 'Manage roles & permissions',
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

        $viewer = Role::updateOrCreate(['name' => 'Viewer'], ['description' => 'Read-only access to accounting reports', 'is_super' => false]);
        $viewer->permissions()->sync(Permission::whereIn('name', [
            'master-groups.view', 'accounts.reports',
        ])->pluck('id'));

        $admin = User::updateOrCreate(
            ['email' => 'ttusher007@gmail.com'],
            ['name' => 'Admin', 'password' => 'Bismillah@Everyday@2026', 'is_active' => true],
        );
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
