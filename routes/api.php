<?php

use Illuminate\Support\Facades\Route;
use SmartGuyCodes\Billing\Http\Controllers\Api;

// ─────────────────────────────────────────────────────────────────────────────
// Mobile money callbacks (no auth — Safaricom calls these directly)
// Safaricom rejects URLs containing words such as "mpesa", "safaricom" or
// "query", so none of these paths may contain them.
// ─────────────────────────────────────────────────────────────────────────────
Route::prefix('api/webhooks/mobile')
    ->name('billing.webhooks.mobile.')
    ->group(function () {
        Route::post('stk-callback', [Api\WebhookController::class, 'mpesaCallback'])->name('stk-callback');
        Route::post('c2b/validate', [Api\WebhookController::class, 'mpesaValidation'])->name('c2b.validate');
        Route::post('c2b/confirm',  [Api\WebhookController::class, 'mpesaConfirmation'])->name('c2b.confirm');
        Route::post('b2c/result',   [Api\WebhookController::class, 'b2cResult'])->name('b2c.result');
        Route::post('b2c/timeout',  [Api\WebhookController::class, 'b2cTimeout'])->name('b2c.timeout');
    });

// ─────────────────────────────────────────────────────────────────────────────
// Billing API (auth:sanctum or your preferred guard)
// ─────────────────────────────────────────────────────────────────────────────
Route::prefix('api/billing')
    ->middleware(['api', 'auth:sanctum'])
    ->name('billing.api.')
    ->group(function () {

        // Initiate payment (STK push etc.)
        Route::post('pay',                [Api\PaymentController::class, 'initiate'])->name('pay');
        Route::get('transactions/{ref}',  [Api\PaymentController::class, 'status'])->name('transaction.status');
        Route::post('transactions/{ref}/verify', [Api\PaymentController::class, 'verify'])->name('transaction.verify');

        // Subscriptions
        Route::get('subscription',        [Api\SubscriptionController::class, 'current'])->name('subscription.current');
        Route::post('subscribe',          [Api\SubscriptionController::class, 'subscribe'])->name('subscribe');
        Route::delete('subscription',     [Api\SubscriptionController::class, 'cancel'])->name('subscription.cancel');
        Route::post('subscription/resume',[Api\SubscriptionController::class, 'resume'])->name('subscription.resume');

        // Plans
        Route::get('plans',               [Api\PlanController::class, 'index'])->name('plans.index');

        // Invoices
        Route::get('invoices',            [Api\InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/{invoice}',  [Api\InvoiceController::class, 'show'])->name('invoices.show');

    });