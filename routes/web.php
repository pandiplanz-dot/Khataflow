<?php

use App\Http\Controllers\Accounting\AccountController;
use App\Http\Controllers\Accounting\BankingController;
use App\Http\Controllers\Accounting\JournalController;
use App\Http\Controllers\Accounting\ReportController;
use App\Http\Controllers\Contacts\CustomerController;
use App\Http\Controllers\Contacts\CustomerPortalController;
use App\Http\Controllers\Contacts\VendorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\Organization\AuditLogController;
use App\Http\Controllers\Organization\CompanyController;
use App\Http\Controllers\Organization\CompanySetupController;
use App\Http\Controllers\Organization\ExpenseCategoryController;
use App\Http\Controllers\Organization\InvoiceSettingsController;
use App\Http\Controllers\Organization\PaymentModeController;
use App\Http\Controllers\Organization\PaymentTermController;
use App\Http\Controllers\Organization\ReminderRuleController;
use App\Http\Controllers\Organization\RoleController;
use App\Http\Controllers\Organization\TaxRateController;
use App\Http\Controllers\Organization\UnitController;
use App\Http\Controllers\Organization\UserController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\Purchases\BillController;
use App\Http\Controllers\Purchases\ExpenseController;
use App\Http\Controllers\Purchases\VendorPaymentController;
use App\Http\Controllers\Sales\CreditNoteController;
use App\Http\Controllers\Sales\EstimateController;
use App\Http\Controllers\Sales\InvoiceController;
use App\Http\Controllers\Sales\PaymentController;
use App\Http\Controllers\Sales\RecurringInvoiceController;
use App\Http\Controllers\Sales\SalesOrderImportController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

// Customer portal: opened with a private link, no login. Rate-limited because the link is the only credential.
Route::middleware(['throttle:60,1', 'portal.headers'])->prefix('portal/{token}')->name('portal.')->controller(PortalController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('invoices/{invoice}/pdf', 'invoicePdf')->whereNumber('invoice')->name('invoices.pdf');
    Route::get('estimates/{estimate}/pdf', 'estimatePdf')->whereNumber('estimate')->name('estimates.pdf');
    Route::get('credit-notes/{creditNote}/pdf', 'creditNotePdf')->whereNumber('creditNote')->name('credit-notes.pdf');
    Route::post('estimates/{estimate}/respond', 'respond')->whereNumber('estimate')->name('estimates.respond');
});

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
        Route::post('customers/{contact}/portal', [CustomerPortalController::class, 'store'])->name('customers.portal.store');
        Route::delete('customers/{contact}/portal', [CustomerPortalController::class, 'destroy'])->name('customers.portal.destroy');

        Route::resource('items', ItemController::class)->except('show');
        Route::patch('items/{item}/status', [ItemController::class, 'updateStatus'])->name('items.status');

        // Before the resource, or "import" would be taken for an estimate id.
        Route::controller(SalesOrderImportController::class)->prefix('estimates/import')->name('estimates.import.')->group(function () {
            Route::get('/', 'create')->name('create');
            Route::post('/', 'preview')->name('preview');
            Route::post('save', 'store')->name('store');
        });
        Route::resource('estimates', EstimateController::class);

        Route::resource('recurring-invoices', RecurringInvoiceController::class);

        Route::post('recurring-invoices/{recurring_invoice}/status', [RecurringInvoiceController::class, 'status'])->name('recurring-invoices.status');
        Route::get('estimates/{estimate}/pdf', [EstimateController::class, 'pdf'])->name('estimates.pdf');
        Route::post('estimates/{estimate}/status', [EstimateController::class, 'markStatus'])->name('estimates.status');
        Route::post('estimates/{estimate}/convert', [EstimateController::class, 'convert'])->name('estimates.convert');

        Route::resource('invoices', InvoiceController::class);
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::post('invoices/{invoice}/mark-sent', [InvoiceController::class, 'markSent'])->name('invoices.mark-sent');
        Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
        Route::post('invoices/{invoice}/send', [InvoiceController::class, 'send'])->name('invoices.send');
        Route::post('invoices/{invoice}/remind', [InvoiceController::class, 'remind'])->name('invoices.remind');

        Route::resource('payments', PaymentController::class)->only(['index', 'create', 'store', 'destroy']);
        Route::resource('credit-notes', CreditNoteController::class)->only(['index', 'create', 'store', 'show', 'destroy']);
        Route::get('credit-notes/{credit_note}/pdf', [CreditNoteController::class, 'pdf'])->name('credit-notes.pdf');

        // Purchases. Bills and expenses take file uploads, so updates arrive as POST with _method=PUT.
        Route::resource('bills', BillController::class);
        Route::get('bills/{bill}/attachment', [BillController::class, 'attachment'])->name('bills.attachment');
        Route::resource('vendor-payments', VendorPaymentController::class)->only(['index', 'create', 'store', 'destroy']);
        Route::resource('expenses', ExpenseController::class)->except('show');

        Route::resource('accounts', AccountController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
        Route::resource('journals', JournalController::class)->only(['index', 'create', 'store', 'show', 'destroy']);
        Route::controller(BankingController::class)->group(function () {
            Route::get('banking', 'index')->name('banking.index');
            Route::post('banking', 'store')->name('banking.store');
            Route::get('banking/sample-statement', 'sample')->name('banking.sample');
            Route::get('banking/{account}', 'show')->name('banking.show');
            Route::put('banking/{account}', 'update')->name('banking.update');
            Route::post('banking/{account}/import', 'import')->name('banking.import');
            Route::post('banking/{account}/auto-match', 'autoMatch')->name('banking.auto-match');
            Route::delete('banking/{account}/imports/{batch}', 'destroyBatch')->name('banking.imports.destroy')->whereUuid('batch');
            Route::post('statement-lines/{line}/match', 'match')->name('statement-lines.match');
            Route::post('statement-lines/{line}/unmatch', 'unmatch')->name('statement-lines.unmatch');
            Route::post('statement-lines/{line}/ignore', 'ignore')->name('statement-lines.ignore');
            Route::post('statement-lines/{line}/record', 'record')->name('statement-lines.record');
        });
        Route::prefix('reports')->name('reports.')->controller(ReportController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('profit-and-loss', 'profitAndLoss')->name('profit-and-loss');
            Route::get('balance-sheet', 'balanceSheet')->name('balance-sheet');
            Route::get('trial-balance', 'trialBalance')->name('trial-balance');
            Route::get('gst', 'gst')->name('gst');
            Route::get('ageing/{kind}', 'ageing')->name('ageing')->whereIn('kind', ['receivables', 'payables']);
        });
        Route::get('expenses/{expense}/receipt', [ExpenseController::class, 'receipt'])->name('expenses.receipt');

        Route::prefix('organization')->group(function () {
            Route::middleware('permission:company.manage')->group(function () {
                Route::get('company', [CompanyController::class, 'edit'])->name('company.edit');
                // POST (not PATCH) so the logo can be uploaded as multipart form data.
                Route::post('company', [CompanyController::class, 'update'])->name('company.update');

                Route::resource('payment-terms', PaymentTermController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::resource('tax-rates', TaxRateController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::resource('units', UnitController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::resource('payment-modes', PaymentModeController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::resource('expense-categories', ExpenseCategoryController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::get('invoice-settings', [InvoiceSettingsController::class, 'edit'])->name('invoice-settings.edit');
                Route::put('invoice-settings', [InvoiceSettingsController::class, 'update'])->name('invoice-settings.update');
            });

            Route::resource('roles', RoleController::class)->except('show');

            Route::get('users', [UserController::class, 'index'])->name('users.index');

            Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');

            Route::resource('reminders', ReminderRuleController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['reminders' => 'reminder_rule']);
            Route::post('users', [UserController::class, 'store'])->name('users.store');
            Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        });
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
