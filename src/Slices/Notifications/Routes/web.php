<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Notifications\Controllers\NotificationWebController;
use LaraSlice\Slices\Notifications\Services\NotificationsGate;

// Notifications slice user web UI. Registered ONLY while the
// gate is on (NotificationsGate): gate off → these routes do
// not exist. Self-service: any authenticated user, own data only.
if (NotificationsGate::enabled()) {
    Route::prefix('notifications')->name('notifications.')->middleware(['web', 'auth'])->group(function () {
        Route::get('/', [NotificationWebController::class, 'index'])->name('index');
        Route::post('/read-all', [NotificationWebController::class, 'markAllRead'])->name('read-all');
        Route::post('/{id}/read', [NotificationWebController::class, 'markRead'])->name('read')->whereNumber('id');
        Route::get('/preferences', [NotificationWebController::class, 'preferences'])->name('preferences');
        Route::post('/preferences', [NotificationWebController::class, 'updatePreferences'])->name('preferences.update');
    });
}
