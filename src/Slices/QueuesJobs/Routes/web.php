<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\QueuesJobs\Controllers\QueueWebController;
use LaraSlice\Slices\QueuesJobs\Services\QueuesGate;

// Queues/Jobs slice admin web UI. Registered ONLY while the
// gate is on (QueuesGate): gate off → these routes do not exist.
if (QueuesGate::enabled()) {
    Route::prefix('queues')->name('queues.')->middleware(['web', 'auth'])->group(function () {
        Route::get('/', [QueueWebController::class, 'index'])->name('index');
        Route::post('/failed/bulk-retry', [QueueWebController::class, 'bulkRetry'])->name('failed.bulk-retry');
        Route::post('/failed/{id}/retry', [QueueWebController::class, 'retry'])->name('failed.retry');
        Route::post('/failed/{id}/forget', [QueueWebController::class, 'forget'])->name('failed.forget');
    });
}
