<?php

use App\Http\Controllers\Organization\CompanyController;
use App\Http\Controllers\Organization\CompanySetupController;
use App\Http\Controllers\Organization\RoleController;
use App\Http\Controllers\Organization\UserController;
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
        Route::get('dashboard', function () {
            return Inertia::render('dashboard');
        })->name('dashboard');

        Route::prefix('organization')->group(function () {
            Route::middleware('permission:company.manage')->group(function () {
                Route::get('company', [CompanyController::class, 'edit'])->name('company.edit');
                // POST (not PATCH) so the logo can be uploaded as multipart form data.
                Route::post('company', [CompanyController::class, 'update'])->name('company.update');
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
