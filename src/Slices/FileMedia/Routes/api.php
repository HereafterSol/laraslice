<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\FileMedia\Controllers\MediaApiController;
use LaraSlice\Slices\FileMedia\Services\MediaGate;

// File/Media slice API surface. Registered ONLY while the
// gate is on (MediaGate): gate off → these routes do not exist.
if (MediaGate::enabled()) {
    Route::prefix('media')->middleware(['auth:sanctum'])->name('api.media.')->group(function () {
        Route::post('/', [MediaApiController::class, 'store'])->name('store');
        Route::get('/{id}', [MediaApiController::class, 'show'])->name('show')->whereNumber('id');
        Route::get('/{id}/download', [MediaApiController::class, 'download'])->name('download')->whereNumber('id');
        Route::get('/{id}/preview', [MediaApiController::class, 'preview'])->name('preview')->whereNumber('id');
        Route::delete('/{id}', [MediaApiController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });
}
