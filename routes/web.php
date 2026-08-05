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

    // Administration
    Route::livewire('/branches', 'pages::branches')->name('branches.manage');
    Route::livewire('/users', 'pages::users')->name('users.manage');
    Route::livewire('/roles', 'pages::roles')->name('roles.manage');
});
