<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\DataImport\Controllers\DataImportApiController;
use LaraSlice\Slices\DataImport\Services\DataImportGate;

// Data Import slice API surface. Registered ONLY while the
// gate is on (DataImportGate): gate off → these routes do not exist.
if (DataImportGate::enabled()) {
    Route::prefix('dataimport')->middleware(['auth:sanctum'])->name('api.dataimport.')->group(function () {
        Route::get('/definitions', [DataImportApiController::class, 'definitions'])->name('definitions');
        Route::post('/dry-run', [DataImportApiController::class, 'dryRun'])->name('dry-run');
        Route::post('/commit', [DataImportApiController::class, 'commit'])->name('commit');
        Route::get('/history', [DataImportApiController::class, 'history'])->name('history');
    });
}
