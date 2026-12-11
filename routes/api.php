<?php

declare(strict_types=1);

use App\Http\Controllers\Api\DocsController;
use App\Http\Controllers\Api\EscrowApiController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Escrow REST API
|--------------------------------------------------------------------------
| Authenticated with bearer API tokens (settings/api-tokens). The full
| contract lives in public/openapi.yaml and is served at /api/documentation.
*/

Route::post('/webhooks/payments/{provider}', [WebhookController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('webhooks.payments');

Route::get('/documentation', [DocsController::class, 'index'])->name('api.docs');
Route::get('/openapi.yaml', [DocsController::class, 'openapi'])->name('api.openapi');

Route::prefix('escrow')->name('api.escrow.')->middleware('escrow.api.token')->group(function () {
    Route::get('/transactions', [EscrowApiController::class, 'index'])->name('transactions.index');
    Route::post('/transactions', [EscrowApiController::class, 'store'])->middleware('throttle:10,1')->name('transactions.store');
    Route::get('/transactions/{transaction}', [EscrowApiController::class, 'show'])->name('transactions.show');
    Route::get('/transactions/{transaction}/timeline', [EscrowApiController::class, 'timeline'])->name('transactions.timeline');
    Route::get('/transactions/{transaction}/ledger', [EscrowApiController::class, 'ledger'])->name('transactions.ledger');

    Route::post('/transactions/{transaction}/accept', [EscrowApiController::class, 'accept'])->name('transactions.accept');
    Route::post('/transactions/{transaction}/fund', [EscrowApiController::class, 'fund'])->middleware('throttle:10,1')->name('transactions.fund');
    Route::post('/transactions/{transaction}/milestones', [EscrowApiController::class, 'storeMilestone'])->name('transactions.milestones.store');
    Route::post('/transactions/{transaction}/milestones/{milestone}/submit', [EscrowApiController::class, 'submitMilestone'])->name('transactions.milestones.submit');
    Route::post('/transactions/{transaction}/milestones/{milestone}/approve', [EscrowApiController::class, 'approveMilestone'])->name('transactions.milestones.approve');
    Route::post('/transactions/{transaction}/release', [EscrowApiController::class, 'release'])->middleware('throttle:10,1')->name('transactions.release');
    Route::post('/transactions/{transaction}/disputes', [EscrowApiController::class, 'storeDispute'])->middleware('throttle:10,1')->name('transactions.disputes.store');
    Route::post('/transactions/{transaction}/refunds', [EscrowApiController::class, 'refund'])->middleware('throttle:10,1')->name('transactions.refunds.store');
});
