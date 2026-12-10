<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\QueuesJobs\Controllers\QueueApiController;
use LaraSlice\Slices\QueuesJobs\Services\QueuesGate;

// Queues/Jobs slice API surface. Registered ONLY while the
// gate is on (QueuesGate): gate off → these routes do not exist.
if (QueuesGate::enabled()) {
    Route::prefix('queues')->middleware(['auth:sanctum'])->name('api.queues.')->group(function () {
        Route::get('/health', [QueueApiController::class, 'health'])->name('health');
        Route::get('/registry', [QueueApiController::class, 'registry'])->name('registry');
        Route::get('/failed', [QueueApiController::class, 'failedIndex'])->name('failed.index');
        Route::post('/failed/{id}/retry', [QueueApiController::class, 'retry'])->name('failed.retry');
        Route::delete('/failed/{id}', [QueueApiController::class, 'forget'])->name('failed.forget');
    });
}
