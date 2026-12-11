<?php

use App\Http\Controllers\Contacts\CustomerController;
use App\Http\Controllers\Contacts\VendorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\Organization\CompanyController;
use App\Http\Controllers\Organization\CompanySetupController;
use App\Http\Controllers\Organization\InvoiceSettingsController;
use App\Http\Controllers\Organization\PaymentModeController;
use App\Http\Controllers\Organization\PaymentTermController;
use App\Http\Controllers\Organization\RoleController;
use App\Http\Controllers\Organization\TaxRateController;
use App\Http\Controllers\Organization\UnitController;
use App\Http\Controllers\Organization\UserController;
use App\Http\Controllers\Sales\InvoiceController;
use App\Http\Controllers\Sales\PaymentController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    // Creating a company (onboarding, or adding another one) and switching between companies.
    Route::get('company/setup', [CompanySetupController::class, 'create'])->name('company.setup');
    Route::post('company/setup', [CompanySetupController::class, 'store'])->name('company.setup.store');
    Route::post('company/switch/{company}', [CompanySetupController::class, 'switch'])->name('company.switch');

    Route::middleware('company')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // Customers and vendors share one controller and table; {contact} is resolved company-scoped.
        foreach (['customers' => CustomerController::class, 'vendors' => VendorController::class] as $name => $controller) {
            Route::resource($name, $controller)->except('show')->parameters([$name => 'contact']);
            Route::patch("{$name}/{contact}/status", [$controller, 'updateStatus'])->name("{$name}.status");
        }

        Route::resource('items', ItemController::class)->except('show');
        Route::patch('items/{item}/status', [ItemController::class, 'updateStatus'])->name('items.status');

        Route::resource('invoices', InvoiceController::class);
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::post('invoices/{invoice}/mark-sent', [InvoiceController::class, 'markSent'])->name('invoices.mark-sent');
        Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
        Route::post('invoices/{invoice}/send', [InvoiceController::class, 'send'])->name('invoices.send');

        Route::resource('payments', PaymentController::class)->only(['index', 'create', 'store', 'destroy']);

        Route::prefix('organization')->group(function () {
            Route::middleware('permission:company.manage')->group(function () {
                Route::get('company', [CompanyController::class, 'edit'])->name('company.edit');
                // POST (not PATCH) so the logo can be uploaded as multipart form data.
                Route::post('company', [CompanyController::class, 'update'])->name('company.update');

                Route::resource('payment-terms', PaymentTermController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::resource('tax-rates', TaxRateController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::resource('units', UnitController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::resource('payment-modes', PaymentModeController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::get('invoice-settings', [InvoiceSettingsController::class, 'edit'])->name('invoice-settings.edit');
                Route::put('invoice-settings', [InvoiceSettingsController::class, 'update'])->name('invoice-settings.update');
            });

            Route::resource('roles', RoleController::class)->except('show');

            Route::get('users', [UserController::class, 'index'])->name('users.index');
            Route::post('users', [UserController::class, 'store'])->name('users.store');
            Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        });
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
