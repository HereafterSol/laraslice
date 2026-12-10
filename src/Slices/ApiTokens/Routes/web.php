<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\ApiTokens\Controllers\ApiTokenWebController;
use LaraSlice\Slices\ApiTokens\Services\ApiTokensGate;

// API Tokens slice admin web UI. Loaded by SliceManager with the
// `web` middleware group, the way the other package slices
// register theirs. Registered ONLY while the gate is on
// (ApiTokensGate): gate off → these routes do not exist.
if (ApiTokensGate::enabled()) {
    Route::prefix('admin/api-tokens')->name('apitokens.')->middleware(['web', 'auth'])->group(function () {
        Route::get('/', [ApiTokenWebController::class, 'index'])->name('index');
        Route::post('/', [ApiTokenWebController::class, 'store'])->name('store');
        Route::post('/{id}/revoke', [ApiTokenWebController::class, 'revoke'])->name('revoke')->whereNumber('id');
    });
}
