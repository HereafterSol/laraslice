<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Audit\Controllers\AuditApiController;

// Audit slice API surface. Loaded by SliceManager under the /api
// prefix with the `api` middleware group, the way the other
// package slices register theirs (Settings pattern).
Route::prefix('audit')->middleware(['auth:sanctum'])->name('api.audit.')->group(function () {
    Route::get('/', [AuditApiController::class, 'index'])->name('index');
});
