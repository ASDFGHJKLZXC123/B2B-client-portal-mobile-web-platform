<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // -------------------------------------------------------------------------
    // Webhook receiver — no JWT auth, signature verified by middleware
    // -------------------------------------------------------------------------
    Route::post('webhooks/payment-provider', [WebhookController::class, 'handle'])
        ->middleware('webhook.verify');


    Route::prefix('auth')->group(function () {

        // Rate-limited public endpoints (5 attempts/min per IP)
        Route::middleware('throttle:5,1')->group(function () {
            Route::post('register', [AuthController::class, 'register']);
            Route::post('login',    [AuthController::class, 'login']);
        });

        // Token-required auth endpoints (no rate limit — already authenticated)
        Route::middleware('jwt.auth')->group(function () {
            Route::post('logout',  [AuthController::class, 'logout']);
            Route::post('refresh', [AuthController::class, 'refresh']);
            Route::get('me',       [AuthController::class, 'me']);
        });
    });

    // Protected routes — all require a valid JWT
    Route::middleware('jwt.auth')->group(function () {

        // Profile management (any authenticated user)
        Route::get('account/profile',          [AccountController::class, 'profile']);
        Route::patch('account/profile',        [AccountController::class, 'updateProfile']);
        Route::post('account/change-password', [AccountController::class, 'changePassword']);

        // Account & transaction data
        // Clients see their own data; managers/admins may pass ?user_id= to target any user.
        Route::get('account',                             [AccountController::class, 'summary']);
        Route::get('account/transactions',               [AccountController::class, 'transactions']);
        Route::get('account/transactions/{transaction}', [AccountController::class, 'transaction']);

        // Documents — statement generation and download
        Route::post('documents/statements',          [DocumentController::class, 'requestStatement']);
        Route::get('documents',                      [DocumentController::class, 'index']);
        Route::get('documents/{document}',           [DocumentController::class, 'show'])->name('api.documents.show');
        Route::get('documents/{document}/download',  [DocumentController::class, 'download'])->name('api.documents.download');

        // Notifications
        Route::get('notifications',                  [NotificationController::class, 'index']);
        Route::post('notifications/read-all',        [NotificationController::class, 'markAllRead']);
        Route::post('notifications/{notification}/read',    [NotificationController::class, 'markRead']);
        Route::delete('notifications/{notification}',       [NotificationController::class, 'destroy']);

        // Admin-only — returns 403 for non-admin tokens
        Route::middleware('role:admin')->group(function () {
            Route::get('account/admin-summary', [AccountController::class, 'adminSummary']);
        });
    });
});
