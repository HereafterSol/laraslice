<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Webhooks\Controllers\WebhookApiController;
use LaraSlice\Slices\Webhooks\Services\WebhooksGate;

// Webhooks slice API surface. Registered ONLY while the gate is
// on (WebhooksGate): gate off → these routes do not exist.
if (WebhooksGate::enabled()) {
    Route::prefix('webhooks')->middleware(['auth:sanctum'])->name('api.webhooks.')->group(function () {
        Route::get('/', [WebhookApiController::class, 'index'])->name('index');
        Route::post('/', [WebhookApiController::class, 'store'])->name('store');
        Route::post('/{id}/disable', [WebhookApiController::class, 'disable'])->name('disable')->whereNumber('id');
        Route::get('/deliveries', [WebhookApiController::class, 'deliveries'])->name('deliveries');
        Route::post('/deliveries/{id}/redrive', [WebhookApiController::class, 'redrive'])->name('redrive')->whereNumber('id');
    });
}
