<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::middleware('guest')->group(function () {
    Route::livewire('/login', 'pages::login')->name('login');
});

Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::middleware(['auth', 'acl'])->group(function () {
    Route::livewire('/dashboard', 'pages::dashboard')->name('dashboard');

    // Chart of accounts
    Route::livewire('/accounts/master-groups', 'pages::master-groups')->name('master-groups.view');
    Route::livewire('/accounts/groups', 'pages::account-groups')->name('account-groups.manage');
    Route::livewire('/accounts/ledgers', 'pages::ledgers')->name('ledgers.manage');

    // Vouchers
    Route::livewire('/accounts/journals', 'pages::journals')->name('journals.manage');
    Route::livewire('/accounts/journals/create', 'pages::journals.form')->name('journals.create');
    Route::livewire('/accounts/journals/create/receipt', 'pages::journals.receipt')->name('journals.create.receipt');
    Route::livewire('/accounts/journals/create/payment', 'pages::journals.payment')->name('journals.create.payment');
    Route::livewire('/accounts/journals/create/contra', 'pages::journals.contra')->name('journals.create.contra');
    Route::livewire('/accounts/journals/{journal}/edit', 'pages::journals.form')->name('journals.edit');
    Route::livewire('/accounts/journals/{journal}/edit/receipt', 'pages::journals.receipt')->name('journals.edit.receipt');
    Route::livewire('/accounts/journals/{journal}/edit/payment', 'pages::journals.payment')->name('journals.edit.payment');
    Route::livewire('/accounts/journals/{journal}/edit/contra', 'pages::journals.contra')->name('journals.edit.contra');

    // Reports
    Route::livewire('/accounts/reports/ledger', 'pages::reports.ledger')->name('reports.ledger');
    Route::livewire('/accounts/reports/profit-loss', 'pages::reports.profit-loss')->name('reports.pl');
    Route::livewire('/accounts/reports/balance-sheet', 'pages::reports.balance-sheet')->name('reports.balance-sheet');
    Route::livewire('/accounts/reports/trial-balance', 'pages::reports.trial-balance')->name('reports.trial-balance');
    Route::livewire('/accounts/reports/day-book', 'pages::reports.day-book')->name('reports.day-book');

    // Production masters
    Route::livewire('/production/buyers', 'pages::production.buyers')->name('buyers.manage');
    Route::livewire('/production/styles', 'pages::production.styles')->name('styles.manage');
    Route::livewire('/production/units', 'pages::production.units')->name('production-units.manage');
    Route::livewire('/production/stages', 'pages::production.stages')->name('production-stages.manage');
    Route::livewire('/production/catalog', 'pages::production.catalog')->name('catalog.manage');

    // Sales orders
    Route::livewire('/production/orders', 'pages::production.orders')->name('sales-orders.manage');
    Route::livewire('/production/orders/create', 'pages::production.order-form')->name('sales-orders.create');
    Route::livewire('/production/orders/{salesOrder}/edit', 'pages::production.order-form')->name('sales-orders.edit');
    Route::livewire('/production/orders/{salesOrder}', 'pages::production.order-show')->name('sales-orders.show');

    // Daily production entry
    Route::livewire('/production/daily-entry', 'pages::production.daily-entry')->name('production.entry');

    // Production reports
    Route::livewire('/production/reports/progress', 'pages::reports.production-progress')->name('production.reports.progress');
    Route::livewire('/production/reports/wip', 'pages::reports.production-wip')->name('production.reports.wip');

    // Delivery challans (shipments)
    Route::livewire('/production/challans', 'pages::production.challans')->name('delivery-challans.manage');
    Route::livewire('/production/challans/create', 'pages::production.challan-form')->name('delivery-challans.create');
    Route::livewire('/production/challans/{deliveryChallan}/edit', 'pages::production.challan-form')->name('delivery-challans.edit');
    Route::livewire('/production/challans/{deliveryChallan}/print', 'pages::production.challan-print')->name('delivery-challans.print');

    // Procurement
    Route::livewire('/procurement/suppliers', 'pages::procurement.suppliers')->name('suppliers.manage');
    Route::livewire('/procurement/items', 'pages::procurement.items')->name('inventory-items.manage');
    Route::livewire('/procurement/purchase-orders', 'pages::procurement.purchase-orders')->name('purchase-orders.manage');
    Route::livewire('/procurement/purchase-orders/create', 'pages::procurement.po-form')->name('purchase-orders.create');
    Route::livewire('/procurement/purchase-orders/{purchaseOrder}/edit', 'pages::procurement.po-form')->name('purchase-orders.edit');
    Route::livewire('/procurement/purchase-orders/{purchaseOrder}/print', 'pages::procurement.po-print')->name('purchase-orders.print');

    // Inventory
    Route::livewire('/inventory/entry', 'pages::inventory.entry')->name('inventory.entry');
    Route::livewire('/inventory/stock', 'pages::reports.stock')->name('inventory.reports.stock');
    Route::livewire('/inventory/movements', 'pages::reports.stock-movements')->name('inventory.reports.movements');
    Route::livewire('/inventory/finished-goods', 'pages::reports.finished-goods')->name('inventory.reports.finished-goods');

    // Costing
    Route::livewire('/production/reports/costing', 'pages::reports.order-costing')->name('order-costing.reports');

    // Export documents (LCs & commercial invoices)
    Route::livewire('/export/lcs', 'pages::export.lcs')->name('export-docs.manage');
    Route::livewire('/export/invoices', 'pages::export.invoices')->name('export-docs.invoices');
    Route::livewire('/export/invoices/create', 'pages::export.invoice-form')->name('export-docs.invoices.create');
    Route::livewire('/export/invoices/{commercialInvoice}/edit', 'pages::export.invoice-form')->name('export-docs.invoices.edit');
    Route::livewire('/export/invoices/{commercialInvoice}/print', 'pages::export.invoice-print')->name('export-docs.invoices.print');

    // Administration
    Route::livewire('/settings/integration', 'pages::integration-settings')->name('integration.settings');
    Route::livewire('/branches', 'pages::branches')->name('branches.manage');
    Route::livewire('/users', 'pages::users')->name('users.manage');
    Route::livewire('/roles', 'pages::roles')->name('roles.manage');
});
