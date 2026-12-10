<?php

namespace LaraSlice\Slices\QueuesJobs\Services;

/**
 * The Queues/Jobs slice gate (mirrors NotificationsGate). The
 * slice's HTTP surface ships inert: routes are registered only
 * while the gate is on. When the gate is on, the NT-R7 dispatch
 * port is also rebound to this slice's queue-backed dispatcher
 * (see LaraSliceServiceProvider::boot). Services themselves are
 * NOT gated — the registry and health reads are pure governance
 * over the queue store.
 *
 * Keys:
 *   config: laraslice.queues.enabled   (default: null → env)
 *   env:    LARASLICE_QUEUES_ENABLED   (default: false)
 */
class QueuesGate
{
    public static function enabled(): bool
    {
        $configured = config('laraslice.queues.enabled');
        if ($configured !== null) {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return filter_var(env('LARASLICE_QUEUES_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }
}
