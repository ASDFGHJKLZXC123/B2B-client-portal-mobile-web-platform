<?php

use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SyncController;
use Illuminate\Support\Facades\Route;

// -------------------------------------------------------------------------
// Auth — rate-limited, no session guard required yet
// -------------------------------------------------------------------------

Route::middleware('throttle:3,1')->group(function () {
    Route::get('/admin/login',  [AdminAuthController::class, 'showLogin'])->name('admin.login');
    Route::post('/admin/login', [AdminAuthController::class, 'login'])->name('admin.login.post');
});

Route::post('/admin/logout', [AdminAuthController::class, 'logout'])
    ->name('admin.logout')
    ->middleware('auth');

// -------------------------------------------------------------------------
// Protected panel — admin and manager roles only
// -------------------------------------------------------------------------

Route::prefix('admin')
    ->middleware(['auth', 'admin'])
    ->name('admin.')
    ->group(function () {

        // Dashboard & read pages
        Route::get('/',              [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/users',         [DashboardController::class, 'users'])->name('users');
        Route::get('/users/{user}',  [DashboardController::class, 'user'])->name('users.show');
        Route::get('/accounts',      [DashboardController::class, 'accounts'])->name('accounts');
        Route::get('/accounts/{account}', [DashboardController::class, 'account'])->name('accounts.show');

        // Write actions — authorization checked in controller via UserPolicy
        Route::post('/users/{user}/deactivate',     [DashboardController::class, 'deactivate'])->name('users.deactivate');
        Route::post('/users/{user}/reactivate',     [DashboardController::class, 'reactivate'])->name('users.reactivate');
        Route::post('/users/{user}/reset-password', [DashboardController::class, 'resetPassword'])->name('users.reset-password');
        Route::post('/users/{user}/sync',           [SyncController::class, 'syncUser'])->name('users.sync');

        // Reports
        Route::get('/reports',                          [ReportController::class, 'index'])->name('reports');
        Route::post('/reports',                         [ReportController::class, 'generate'])->name('reports.generate');
        Route::get('/reports/{report}/download',        [ReportController::class, 'download'])->name('reports.download');

        // Sync status & monitoring
        Route::get('/sync', [SyncController::class, 'index'])->name('sync');
    });
