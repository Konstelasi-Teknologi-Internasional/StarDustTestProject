<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanyDashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\PlatformDashboardController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WarehouseStaffController;
use Illuminate\Support\Facades\Route;

// --- Guest Authentication Routes ---
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');

    Route::get('/forgot-password', [AuthController::class, 'showForgotPasswordForm'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPasswordForm'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

// --- Authenticated App Routes ---
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', function () {
        return auth()->check()
            ? redirect(auth()->user()->dashboardRoute())
            : redirect()->route('login');
    });

    Route::get('/dashboard', function () {
        return auth()->check()
            ? redirect(auth()->user()->dashboardRoute())
            : redirect()->route('login');
    })->name('dashboard');

    // Platform Admin Only Actions (Dashboard, App Mode Toggle, Company Creation)
    Route::middleware('role:admin_platform,admin')->group(function () {
        Route::get('/platform/dashboard', [PlatformDashboardController::class, 'index'])->name('platform.dashboard');
        Route::post('/app-mode/toggle', [AuthController::class, 'toggleAppMode'])->name('app-mode.toggle');

        Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');
    });

    // Company Admin Only Actions (Company Dashboard, Warehouse Creation)
    Route::middleware('role:admin_perusahaan')->group(function () {
        Route::get('/company/dashboard', [CompanyDashboardController::class, 'index'])->name('company.dashboard');
        Route::get('warehouses/create', [WarehouseController::class, 'create'])->name('warehouses.create');
        Route::post('warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
    });

    // Platform & Company Admin Actions (Viewing Companies)
    Route::middleware('role:admin_platform,admin,admin_perusahaan')->group(function () {
        Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::post('companies/{company}/select', [CompanyController::class, 'select'])->name('companies.select');
    });

    // User Registration (Platform Admin, Company Admin, and Warehouse Admin)
    Route::middleware('role:admin_platform,admin,admin_perusahaan,admin_gudang')->group(function () {
        Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
        Route::post('/register', [AuthController::class, 'register'])->name('register.post');
    });

    // Company Admin & Warehouse Admin: Staff Access Management, Inventory Delete, Bulk Import
    Route::middleware('role:admin_perusahaan,admin_gudang')->group(function () {
        Route::delete('inventory/{inventory}', [InventoryController::class, 'destroy'])->name('inventory.destroy');
        Route::post('inventory/bulk-import', [InventoryController::class, 'bulkImport'])->name('inventory.bulk-import');

        Route::get('/staff', [WarehouseStaffController::class, 'index'])->name('staff.index');
        Route::get('/staff/{warehouse}/edit', [WarehouseStaffController::class, 'edit'])->name('staff.edit');
        Route::put('/staff/{warehouse}', [WarehouseStaffController::class, 'update'])->name('staff.update');
    });

    // General Inventory Routes (Admin Platform, Admin Gudang, Staff Gudang)
    Route::get('inventory/bulk-import/status/{jobId}', [InventoryController::class, 'bulkImportStatus'])->name('inventory.bulk-import.status');
    Route::post('inventory/{inventory}/stock-in', [InventoryController::class, 'stockIn'])->name('inventory.stock-in');
    Route::post('inventory/{inventory}/stock-out', [InventoryController::class, 'stockOut'])->name('inventory.stock-out');

    Route::resource('inventory', InventoryController::class)->except(['destroy']);
});
