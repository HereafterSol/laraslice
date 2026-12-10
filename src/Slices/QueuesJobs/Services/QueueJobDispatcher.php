<?php

namespace LaraSlice\Slices\QueuesJobs\Services;

use Illuminate\Contracts\Bus\Dispatcher;
use LaraSlice\Slices\Notifications\Contracts\JobDispatcherInterface;

/**
 * The QJ dispatcher (QJ-R3): the real, queue-backed
 * implementation of the Notifications NT-R7 dispatch port.
 *
 * It resolves the job's registry policy and applies it before
 * handing the job to Laravel's bus dispatcher, which routes it
 * through the configured queue connection — the DATABASE
 * driver is the documented default (config/queue.php of the
 * host app; no Redis or broker is required):
 *
 *   - queue: applied via the job's onQueue() (Queueable);
 *   - attempts / timeout / backoff: applied to the job's
 *     declared tries / timeout / backoff properties when the
 *     job class declares them (Laravel's queued-job handler
 *     reads exactly those properties). Jobs that do not declare
 *     them still get queue routing; declaring them is the job
 *     author's opt-in to full policy, and the registry test
 *     corpus job declares all three.
 *
 * When the Queues gate is on, LaraSliceServiceProvider rebinds
 * JobDispatcherInterface to this class — NT's
 * FlushNotificationDigest and any other port consumer then run
 * on the real queue with zero call-site changes (NT-R7).
 */
class QueueJobDispatcher implements JobDispatcherInterface
{
    public function __construct(protected JobRegistry $registry) {}

    public function dispatch(object $job): void
    {
        $policy = $this->registry->policyFor($job::class);

        if (method_exists($job, 'onQueue')) {
            $job->onQueue($policy['queue']);
        }
        if (property_exists($job, 'tries')) {
            $job->tries = $policy['attempts'];
        }
        if (property_exists($job, 'timeout')) {
            $job->timeout = $policy['timeout'];
        }
        if (property_exists($job, 'backoff')) {
            $job->backoff = $policy['backoff'];
        }

        app(Dispatcher::class)->dispatch($job);
    }
}
