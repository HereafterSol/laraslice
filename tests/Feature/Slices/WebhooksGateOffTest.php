<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Webhooks\Services\WebhooksGate;
use LaraSlice\Tests\TestCase;

/**
 * Webhooks slice, gate OFF (the shipped default): routes do not
 * exist and the admin/API surface 404s.
 */
class WebhooksGateOffTest extends TestCase
{
    public function test_gate_off_registers_no_slice_routes(): void
    {
        $this->assertFalse(WebhooksGate::enabled());
        $this->assertFalse(Route::has('webhooks.index'));
        $this->assertFalse(Route::has('api.webhooks.index'));

        $user = $this->makeUser(['email' => 'whoff@example.test']);
        $this->actingAs($user)->get('/admin/webhooks')->assertNotFound();
        $this->getJson('/api/webhooks')->assertNotFound();
    }
}
