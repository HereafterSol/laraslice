<?php

namespace LaraSlice\Slices\Notifications\Services;

use LaraSlice\Slices\Notifications\Contracts\JobDispatcherInterface;

/**
 * The shipped default JobDispatcherInterface implementation
 * (NT-R7): runs the job immediately, in-process, resolving its
 * handle() dependencies through the container. Deterministic
 * and dependency-free — the right default for installs without
 * queue workers. QJ replaces this binding, not the call sites.
 */
class SyncJobDispatcher implements JobDispatcherInterface
{
    public function dispatch(object $job): void
    {
        if (method_exists($job, 'handle')) {
            app()->call([$job, 'handle']);
        }
    }
}
