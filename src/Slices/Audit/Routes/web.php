<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Audit\Controllers\AuditWebController;

// Audit slice admin web UI. Registered by SliceManager with the
// other slice web routes; permission gate lives in the controller
// (audit.view), mirroring the API controller.
Route::prefix('audit')->middleware(['web', 'auth'])->name('audit.')->group(function () {
    Route::get('/', [AuditWebController::class, 'index'])->name('index');
    Route::get('/export', [AuditWebController::class, 'export'])->name('export');
    Route::get('/{id}', [AuditWebController::class, 'show'])->name('show')->whereNumber('id');
});
