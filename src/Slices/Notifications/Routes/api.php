<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Notifications\Controllers\NotificationApiController;
use LaraSlice\Slices\Notifications\Services\NotificationsGate;

// Notifications slice API surface. Registered ONLY while the
// gate is on (NotificationsGate): gate off → these routes do
// not exist.
if (NotificationsGate::enabled()) {
    Route::prefix('notifications')->middleware(['auth:sanctum'])->name('api.notifications.')->group(function () {
        Route::get('/', [NotificationApiController::class, 'index'])->name('index');
        Route::post('/read-all', [NotificationApiController::class, 'markAllRead'])->name('read-all');
        Route::post('/{id}/read', [NotificationApiController::class, 'markRead'])->name('read')->whereNumber('id');
        Route::get('/preferences', [NotificationApiController::class, 'getPreferences'])->name('preferences');
        Route::put('/preferences', [NotificationApiController::class, 'setPreference'])->name('preferences.update');
        Route::get('/admin/types', [NotificationApiController::class, 'types'])->name('admin.types');
        Route::get('/admin/templates/{key}', [NotificationApiController::class, 'showTemplate'])->name('admin.templates.show');
        Route::put('/admin/templates/{key}', [NotificationApiController::class, 'updateTemplate'])->name('admin.templates.update');
    });
}
