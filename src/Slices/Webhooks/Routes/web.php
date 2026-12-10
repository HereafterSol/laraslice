<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Webhooks\Controllers\WebhookWebController;
use LaraSlice\Slices\Webhooks\Services\WebhooksGate;

// Webhooks slice admin web UI. Registered ONLY while the gate is
// on (WebhooksGate): gate off → these routes do not exist.
if (WebhooksGate::enabled()) {
    Route::prefix('admin/webhooks')->name('webhooks.')->middleware(['web', 'auth'])->group(function () {
        Route::get('/', [WebhookWebController::class, 'index'])->name('index');
        Route::post('/', [WebhookWebController::class, 'store'])->name('store');
        Route::get('/{id}', [WebhookWebController::class, 'show'])->name('show')->whereNumber('id');
        Route::post('/{id}/disable', [WebhookWebController::class, 'disable'])->name('disable')->whereNumber('id');
        Route::post('/deliveries/{id}/redrive', [WebhookWebController::class, 'redrive'])->name('redrive')->whereNumber('id');
    });
}
