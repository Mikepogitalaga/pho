<?php

use App\Http\Controllers\FacilityController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ReceivingController;
use App\Http\Controllers\ReleaseController;
use App\Http\Controllers\FacilityCategoryAnalyticsController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\CoordinatorController;
use App\Http\Controllers\ProgramManagementController;
use App\Http\Controllers\PasController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\LoginSecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function () {
    Route::get('login', [LoginController::class, 'showLoginForm'])
        ->middleware('guest')
        ->name('login');

    Route::post('login', [LoginController::class, 'login'])
        ->middleware('guest')
        ->name('login.attempt');

    Route::get('register', [RegisterController::class, 'showRegisterForm'])
        ->middleware('guest')
        ->name('register');

    Route::post('register', [RegisterController::class, 'register'])
        ->middleware('guest')
        ->name('register.store');

    Route::post('logout', [LoginController::class, 'logout'])
        ->middleware('auth')
        ->name('logout');

    Route::middleware(['auth', 'active', 'program-user'])->group(function () {
        Route::get('/', [DashboardController::class, 'index']);
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/supply-movement/data', [DashboardController::class, 'supplyMovementData'])->name('dashboard.supply-movement.data');
        Route::get('/dashboard/top-released-items/data', [DashboardController::class, 'topReleasedItemsData'])->name('dashboard.top-released-items.data');
        Route::get('/dashboard/releases-by-facility/data', [DashboardController::class, 'releasesByFacilityData'])->name('dashboard.releases-by-facility.data');
        Route::get('/dashboard/stock-status/data', [DashboardController::class, 'stockStatusData'])->name('dashboard.stock-status.data');
        Route::get('/dashboard/doh', [DashboardController::class, 'dohIndex'])->name('dashboard.doh');
        Route::get('/dashboard/gso', [DashboardController::class, 'gsoIndex'])->name('dashboard.gso');

        Route::get('/analytics/facility-categories', [FacilityCategoryAnalyticsController::class, 'index'])->name('analytics.facility-categories');
        Route::get('/analytics/facility-categories/view', [FacilityCategoryAnalyticsController::class, 'facilityItems'])->name('analytics.facility-categories.view');
        Route::get('/analytics/facility-categories/{facilityCategory}/{facilityName}', [FacilityCategoryAnalyticsController::class, 'detail'])->name('analytics.facility-categories.detail');

        Route::get('items/export', [ItemController::class, 'export'])->name('items.export');
        Route::get('items/print', [ItemController::class, 'printView'])->name('items.print');
        Route::resource('items', ItemController::class)->only(['index', 'show']);
        Route::resource('facilities', FacilityController::class)->only(['index', 'store', 'update', 'destroy']);

        Route::get('items/{item}/{productCode}', [ItemController::class, 'productCodeShow'])->name('items.productcode.show');
        Route::resource('suppliers', SupplierController::class)->except(['show']);
        Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
        Route::get('doh-dashboard/{supplier}', [SupplierController::class, 'dohDashboard'])->name('doh.dashboard');
        Route::get('gso-dashboard/{supplier}', [SupplierController::class, 'gsoDashboard'])->name('gso.dashboard');

        Route::get('receivings', [ReceivingController::class, 'index'])->name('receivings.index');
        Route::get('receivings/export', [ReceivingController::class, 'export'])->name('receivings.export');
        Route::get('receivings/print', [ReceivingController::class, 'printList'])->name('receivings.print-list');
        Route::get('receivings/create', [ReceivingController::class, 'create'])->name('receivings.create');
        Route::get('receivings/import-template', [ReceivingController::class, 'importTemplate'])->name('receivings.import-template');
        Route::post('receivings/import-preview', [ReceivingController::class, 'importPreview'])->name('receivings.import-preview');
        Route::post('receivings/import-store', [ReceivingController::class, 'importStore'])->name('receivings.import-store');
        Route::get('receivings/{receiving}/edit', [ReceivingController::class, 'edit'])->name('receivings.edit');
        Route::put('receivings/{receiving}', [ReceivingController::class, 'update'])->name('receivings.update');
        Route::get('receivings/{receiving}', [ReceivingController::class, 'view'])->name('receivings.view');
        Route::get('receivings/{receiving}/print', [ReceivingController::class, 'print'])->name('receivings.print');
        Route::post('receivings', [ReceivingController::class, 'store'])->name('receivings.store');

        Route::get('releases', [ReleaseController::class, 'index'])->name('releases.index');
        Route::get('releases/export', [ReleaseController::class, 'exportList'])->name('releases.export');
        Route::get('releases/print', [ReleaseController::class, 'printList'])->name('releases.print-list');
        Route::get('releases/create', [ReleaseController::class, 'create'])->name('releases.create');
        Route::get('releases/{release}/edit', [ReleaseController::class, 'edit'])->name('releases.edit');
        Route::get('releases/next-ptr-number/{type}', [ReleaseController::class, 'nextPtrNumber'])->name('releases.next-ptr');
        Route::post('releases', [ReleaseController::class, 'store'])->name('releases.store');
        Route::get('releases/{release}', [ReleaseController::class, 'view'])->name('releases.view');
        Route::get('releases/{release}/print', [ReleaseController::class, 'print'])->name('releases.print');
        Route::put('releases/{release}', [ReleaseController::class, 'update'])->name('releases.update');
        Route::post('releases/{release}/status/{status}', [ReleaseController::class, 'updateStatus'])
            ->where('status', 'released-through-pass|released|canceled|returned|unreleased')
            ->name('releases.status');

        Route::get('reports/liquidation', [ReportController::class, 'liquidation'])->name('reports.liquidation');
        Route::get('reports/liquidation/export', [ReportController::class, 'export'])->name('reports.liquidation.export');
        Route::get('reports/master-file', [ReportController::class, 'masterFile'])->name('reports.master-file');
        Route::get('reports/master-file/export', [ReportController::class, 'masterFileExport'])->name('reports.master-file.export');

        Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');

        // Property Allocation Slip (PAS) Routes
        Route::get('pas', [PasController::class, 'index'])->name('pas.index');
        Route::get('pas/my-requests', [PasController::class, 'myRequests'])->name('pas.my-requests');
        Route::get('pas/create', [PasController::class, 'create'])->name('pas.create');
        Route::post('pas', [PasController::class, 'store'])->name('pas.store');
        Route::get('pas/{pas}/edit', [PasController::class, 'edit'])->name('pas.edit');
        Route::put('pas/{pas}', [PasController::class, 'update'])->name('pas.update');
        Route::get('pas/{pas}', [PasController::class, 'view'])->name('pas.view');
        Route::get('pas/{pas}/print', [PasController::class, 'print'])->name('pas.print');
        Route::post('pas/{pas}/status/{status}', [PasController::class, 'updateStatus'])
            ->where('status', 'Pending|Released|Canceled')
            ->name('pas.status');
        Route::post('pas/{pas}/approve', [PasController::class, 'approveRequest'])->name('pas.approve');
        Route::post('pas/{pas}/reject', [PasController::class, 'rejectRequest'])->name('pas.reject');

        // Self-service profile (every signed-in account, including program users)
        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');

        // Program Management Routes — single unified page
        Route::get('program-management', [ProgramManagementController::class, 'index'])->name('program-management.index');
        Route::post('program-management/programs', [ProgramManagementController::class, 'programsStore'])->name('program-management.programs.store');
        Route::put('program-management/programs/{program}', [ProgramManagementController::class, 'programsUpdate'])->name('program-management.programs.update');
        Route::delete('program-management/programs/{program}', [ProgramManagementController::class, 'programsDestroy'])->name('program-management.programs.destroy');
        Route::post('program-management/coordinators', [ProgramManagementController::class, 'coordinatorsStore'])->name('program-management.coordinators.store');
        Route::put('program-management/coordinators/{coordinator}', [ProgramManagementController::class, 'coordinatorsUpdate'])->name('program-management.coordinators.update');
        Route::delete('program-management/coordinators/{coordinator}', [ProgramManagementController::class, 'coordinatorsDestroy'])->name('program-management.coordinators.destroy');

            // User Management (administrators only)
            Route::middleware(['admin'])->group(function () {
                Route::get('users', [UserController::class, 'index'])->name('users.index');
                Route::get('users/create', [UserController::class, 'create'])->name('users.create');
                Route::post('users', [UserController::class, 'store'])->name('users.store');
                Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
                Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
                Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
                Route::post('users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
                Route::post('users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');

                Route::get('login-security', [LoginSecurityController::class, 'index'])->name('login-security.index');

                // Database Safety Backup & Recovery (administrators only)
                Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
                Route::post('backups', [BackupController::class, 'store'])->name('backups.store');
                Route::get('backups/{filename}/download', [BackupController::class, 'download'])->name('backups.download');
                Route::post('backups/{filename}/restore', [BackupController::class, 'restore'])->name('backups.restore');
                Route::post('backups/upload-restore', [BackupController::class, 'uploadRestore'])->name('backups.upload-restore');
                Route::delete('backups/{filename}', [BackupController::class, 'destroy'])->name('backups.destroy');
            });
    });
});
