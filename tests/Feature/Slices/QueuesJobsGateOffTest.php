<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Notifications\Contracts\JobDispatcherInterface;
use LaraSlice\Slices\Notifications\Services\SyncJobDispatcher;
use LaraSlice\Slices\QueuesJobs\Services\QueuesGate;
use LaraSlice\Tests\TestCase;

/**
 * Queues/Jobs slice, gate OFF (the shipped default): routes do
 * not exist, the surface 404s, and the NT dispatch port keeps
 * its shipped synchronous default binding.
 */
class QueuesJobsGateOffTest extends TestCase
{
    public function test_gate_off_registers_no_slice_routes_and_keeps_sync_port(): void
    {
        $this->assertFalse(QueuesGate::enabled());
        $this->assertFalse(Route::has('queues.index'));
        $this->assertFalse(Route::has('api.queues.health'));
        $this->assertInstanceOf(SyncJobDispatcher::class, app(JobDispatcherInterface::class));

        $user = $this->makeUser(['email' => 'qjoff@example.test']);
        $this->actingAs($user)->get('/queues')->assertNotFound();
        $this->getJson('/api/queues/health')->assertNotFound();
    }
}
