<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\WebhookController;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
});

Route::middleware(['clerk'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/deposit', [TransactionController::class, 'showDeposit'])->name('deposit.show');
    Route::post('/deposit', [TransactionController::class, 'deposit'])->name('deposit.process');

    Route::get('/transfer', [TransactionController::class, 'showTransfer'])->name('transfer.show');
    Route::post('/transfer', [TransactionController::class, 'transfer'])->name('transfer.process');
});

// Stripe Webhook (should not have auth middleware, but we'll exclude CSRF via bootstrap or config)
Route::post('/webhook/stripe', [WebhookController::class, 'handleStripeWebhook'])->name('webhook.stripe')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);
