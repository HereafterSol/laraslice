<?php

namespace LaraSlice\Slices\Notifications\Contracts;

/**
 * The NT-R7 dispatch port. ALL asynchronous work in this slice
 * (queued mail, digest-flush jobs) goes through this interface —
 * never through a concrete queue call at a call site.
 *
 * This slice ships a default synchronous implementation
 * (SyncJobDispatcher) and binds it in the service provider, so
 * the slice works with no queue infrastructure. The future
 * Queues/Jobs slice (QJ) plugs in by rebinding THIS interface
 * to its own dispatcher; no Notifications call site changes.
 *
 * A "job" is any object with a handle() method (Laravel job
 * classes satisfy this via their handle method once dispatched;
 * SyncJobDispatcher invokes handle() directly through the
 * container so job dependencies resolve).
 */
interface JobDispatcherInterface
{
    public function dispatch(object $job): void;
}
