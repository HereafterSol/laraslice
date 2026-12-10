<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\FileMedia\Controllers\MediaWebController;
use LaraSlice\Slices\FileMedia\Services\MediaGate;

// File/Media slice admin web UI. Registered ONLY while the
// gate is on (MediaGate): gate off → these routes do not exist.
if (MediaGate::enabled()) {
    Route::prefix('media')->name('media.')->middleware(['web', 'auth'])->group(function () {
        Route::get('/', [MediaWebController::class, 'index'])->name('index');
        Route::post('/', [MediaWebController::class, 'store'])->name('store');
        Route::post('/bulk-delete', [MediaWebController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::get('/{id}/download', [MediaWebController::class, 'download'])->name('download')->whereNumber('id');
        Route::get('/{id}/preview', [MediaWebController::class, 'preview'])->name('preview')->whereNumber('id');
        Route::get('/{id}', [MediaWebController::class, 'show'])->name('show')->whereNumber('id');
        Route::delete('/{id}', [MediaWebController::class, 'destroy'])->name('destroy')->whereNumber('id');
    });
}
