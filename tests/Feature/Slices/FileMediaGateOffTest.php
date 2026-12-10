<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\FileMedia\Services\MediaGate;
use LaraSlice\Tests\TestCase;

/**
 * File/Media slice, gate OFF (the shipped default): routes do
 * not exist and the admin/API surface 404s.
 */
class FileMediaGateOffTest extends TestCase
{
    public function test_gate_off_registers_no_slice_routes(): void
    {
        $this->assertFalse(MediaGate::enabled());
        $this->assertFalse(Route::has('media.index'));
        $this->assertFalse(Route::has('api.media.store'));

        $user = $this->makeUser(['email' => 'fmoff@example.test']);
        $this->actingAs($user)->get('/media')->assertNotFound();
        $this->getJson('/api/media/1')->assertNotFound();
    }
}
