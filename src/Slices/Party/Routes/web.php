<?php

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Party\Controllers\PartyWebController;

// Party slice admin web UI (UI rebuild S1). Permission gates
// live in the controller (party.view / party.manage).
Route::prefix('parties')->middleware(['web', 'auth'])->name('parties.')->group(function () {
    Route::get('/', [PartyWebController::class, 'index'])->name('index');
    Route::get('/create', [PartyWebController::class, 'create'])->name('create');
    Route::post('/', [PartyWebController::class, 'store'])->name('store');
    Route::get('/{id}', [PartyWebController::class, 'show'])->name('show')->whereNumber('id');
    Route::post('/{id}/transition', [PartyWebController::class, 'transition'])->name('transition')->whereNumber('id');
    Route::post('/{id}/link-principal', [PartyWebController::class, 'linkPrincipal'])->name('link-principal')->whereNumber('id');
    Route::post('/{id}/memberships/{membershipId}/revoke', [PartyWebController::class, 'revokeMembership'])->name('memberships.revoke')->whereNumber('id')->whereNumber('membershipId');
});
