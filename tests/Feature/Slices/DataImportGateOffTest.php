<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\DataImport\Services\DataImportGate;
use LaraSlice\Tests\TestCase;

/**
 * Data Import slice, gate OFF (the shipped default): routes
 * do not exist and the surface 404s.
 */
class DataImportGateOffTest extends TestCase
{
    public function test_gate_off_registers_no_slice_routes(): void
    {
        $this->assertFalse(DataImportGate::enabled());
        $this->assertFalse(Route::has('dataimport.index'));
        $this->assertFalse(Route::has('api.dataimport.definitions'));

        $user = $this->makeUser(['email' => 'dioff@example.test']);
        $this->actingAs($user)->get('/dataimport')->assertNotFound();
        $this->getJson('/api/dataimport/definitions')->assertNotFound();
    }
}
