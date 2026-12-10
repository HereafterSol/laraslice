<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\ApiTokens\Controllers\ApiTokenApiController;
use LaraSlice\Slices\ApiTokens\Services\ApiTokensGate;

// API Tokens slice API surface. Loaded by SliceManager under the
// /api prefix with the `api` middleware group, the way the other
// package slices register theirs. Registered ONLY while the gate
// is on (ApiTokensGate): gate off → these routes do not exist.
if (ApiTokensGate::enabled()) {
    Route::prefix('apitokens')->middleware(['auth:sanctum'])->name('api.apitokens.')->group(function () {
        Route::get('/', [ApiTokenApiController::class, 'index'])->name('index');
        Route::post('/', [ApiTokenApiController::class, 'store'])->name('store');
        Route::get('/admin', [ApiTokenApiController::class, 'adminIndex'])->name('admin.index');
        Route::delete('/admin/{id}', [ApiTokenApiController::class, 'adminDestroy'])->name('admin.destroy')->whereNumber('id');
        Route::delete('/{id}', [ApiTokenApiController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });
}
