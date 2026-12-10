<?php

use App\Enums\Ability;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\ProductExportController;
use App\Http\Controllers\ReceiptController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

/*
| The public demo's one-click logins and each visitor's language. They are
| always registered, so the route cache doesn't depend on DEMO_MODE, and they
| answer 404 unless it is on.
*/
Route::post('demo/login/{role}', [DemoController::class, 'login'])
    ->middleware('guest')
    ->whereIn('role', ['owner', 'admin', 'cashier'])
    ->name('demo.login');

Route::post('demo/language/{locale}', [DemoController::class, 'locale'])
    ->whereIn('locale', ['en', 'id'])
    ->name('demo.locale');

/*
| Every page needs a login, and each one checks its own right on the server
| (the 2018 version left detail pages, print pages and the income and expense
| pages open to anyone). A cashier who types an owner's address gets a 403.
*/
Route::middleware(['auth'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    Route::middleware('can:'.Ability::Sell->value)->group(function () {
        Route::livewire('sales', 'pages::sales.index')->name('sales.index');
        Route::livewire('sales/new', 'pages::sales.create')->name('sales.create');
        Route::livewire('sales/{sale}', 'pages::sales.show')->whereNumber('sale')->name('sales.show');
        Route::get('sales/{sale}/receipt', ReceiptController::class)->whereNumber('sale')->name('sales.receipt');
    });

    Route::middleware('can:'.Ability::Buy->value)->group(function () {
        Route::livewire('purchases', 'pages::purchases.index')->name('purchases.index');
        Route::livewire('purchases/new', 'pages::purchases.create')->name('purchases.create');
        Route::livewire('purchases/{purchase}', 'pages::purchases.show')->whereNumber('purchase')->name('purchases.show');
    });

    Route::middleware('can:'.Ability::ManageCatalog->value)->group(function () {
        Route::livewire('products', 'pages::products.index')->name('products.index');
        Route::livewire('products/new', 'pages::products.form')->name('products.create');
        Route::livewire('products/{product}/edit', 'pages::products.form')->whereNumber('product')->name('products.edit');
        Route::livewire('products/expiry', 'pages::products.expiry')->name('products.expiry');
        Route::livewire('products/import', 'pages::products.import')->name('products.import');
        Route::get('products/export', ProductExportController::class)->name('products.export');
        Route::livewire('categories', 'pages::catalog.categories')->name('categories.index');
        Route::livewire('customers', 'pages::catalog.customers')->name('customers.index');
        Route::livewire('suppliers', 'pages::catalog.suppliers')->name('suppliers.index');
    });

    Route::livewire('users', 'pages::users.index')->middleware('can:'.Ability::ManageUsers->value)->name('users.index');

    Route::livewire('cash-book', 'pages::cash.index')->middleware('can:'.Ability::ViewCashBook->value)->name('cash.index');

    Route::middleware('can:'.Ability::ViewReports->value)->prefix('reports')->name('reports.')->group(function () {
        Route::livewire('profit-and-loss', 'pages::reports.profit')->name('profit');
        Route::livewire('receivables', 'pages::reports.receivables')->name('receivables');
        Route::livewire('payables', 'pages::reports.payables')->name('payables');
        Route::livewire('sales', 'pages::reports.sales')->name('sales');
        Route::livewire('stock', 'pages::reports.stock')->name('stock');
        Route::livewire('stock/{product}', 'pages::reports.stock-card')->whereNumber('product')->name('stock-card');
    });

    Route::livewire('shop-settings', 'pages::shop-settings')->middleware('can:'.Ability::ManageSettings->value)->name('shop-settings');
});

require __DIR__.'/settings.php';
