<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\DataImport\Controllers\DataImportWebController;
use LaraSlice\Slices\DataImport\Services\DataImportGate;

// Data Import slice admin web UI. Registered ONLY while the
// gate is on (DataImportGate): gate off → these routes do not exist.
if (DataImportGate::enabled()) {
    Route::prefix('dataimport')->name('dataimport.')->middleware(['web', 'auth'])->group(function () {
        Route::get('/', [DataImportWebController::class, 'index'])->name('index');
        Route::post('/dry-run', [DataImportWebController::class, 'dryRun'])->name('dry-run');
        Route::post('/commit', [DataImportWebController::class, 'commit'])->name('commit');
        Route::get('/template/{name}', [DataImportWebController::class, 'template'])->name('template');
        Route::get('/report/errors', [DataImportWebController::class, 'errorsCsv'])->name('report.errors');
    });
}
