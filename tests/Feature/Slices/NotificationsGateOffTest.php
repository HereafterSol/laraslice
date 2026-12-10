<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Notifications\Services\NotificationsGate;
use LaraSlice\Tests\TestCase;

/**
 * Notifications slice, gate OFF (the shipped default): routes
 * do not exist and the user/API surface 404s.
 */
class NotificationsGateOffTest extends TestCase
{
    public function test_gate_off_registers_no_slice_routes(): void
    {
        $this->assertFalse(NotificationsGate::enabled());
        $this->assertFalse(Route::has('notifications.index'));
        $this->assertFalse(Route::has('api.notifications.index'));

        $user = $this->makeUser(['email' => 'ntoff@example.test']);
        $this->actingAs($user)->get('/notifications')->assertNotFound();
        $this->getJson('/api/notifications')->assertNotFound();
    }
}
