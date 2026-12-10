<?php

namespace LaraSlice\Tests\Unit\QueuesJobs;

use LaraSlice\Slices\Notifications\Jobs\FlushNotificationDigest;
use LaraSlice\Slices\QueuesJobs\Exceptions\QueuesJobsException;
use LaraSlice\Slices\QueuesJobs\Services\JobRegistry;
use LaraSlice\Slices\QueuesJobs\Services\QueuesGate;
use LaraSlice\Slices\Webhooks\Jobs\DeliverWebhookDelivery;
use LaraSlice\Tests\TestCase;

/**
 * The job registry is policy AS DATA (QJ-R1/R2): shipped
 * entries resolve by class and by logical name; unregistered
 * jobs resolve to the declared default policy flagged
 * registered: false; an invalid entry rejects.
 */
class JobRegistryTest extends TestCase
{
    private function registry(): JobRegistry
    {
        return app(JobRegistry::class);
    }

    public function test_gate_is_off_by_default(): void
    {
        config()->set('laraslice.queues.enabled', null);
        $this->assertFalse(QueuesGate::enabled());
        config()->set('laraslice.queues.enabled', true);
        $this->assertTrue(QueuesGate::enabled());
    }

    public function test_registered_jobs_resolve_by_class(): void
    {
        $policy = $this->registry()->policyFor(FlushNotificationDigest::class);
        $this->assertTrue($policy['registered']);
        $this->assertSame('notifications.digest.flush', $policy['name']);
        $this->assertSame('notifications', $policy['queue']);
        $this->assertSame(3, $policy['attempts']);
        $this->assertSame(120, $policy['timeout']);
        $this->assertSame([10, 60], $policy['backoff']);

        $wh = $this->registry()->policyFor(DeliverWebhookDelivery::class);
        $this->assertSame('webhooks', $wh['queue']);
        $this->assertSame(5, $wh['attempts']);
        $this->assertSame([60, 300, 1500], $wh['backoff']);
    }

    public function test_registered_jobs_resolve_by_logical_name(): void
    {
        $policy = $this->registry()->policyFor('reports.generate');
        $this->assertTrue($policy['registered']);
        $this->assertSame('GenerateReport', $policy['job']);
        $this->assertSame('reports', $policy['queue']);
        $this->assertSame(2, $policy['attempts']);
    }

    public function test_unregistered_job_gets_default_policy_flagged(): void
    {
        $policy = $this->registry()->policyFor('MysteryJob');
        $this->assertFalse($policy['registered']);
        $this->assertNull($policy['name']);
        $this->assertSame('default', $policy['queue']);
        $this->assertSame(3, $policy['attempts']);
        $this->assertSame(60, $policy['timeout']);
        $this->assertSame([10, 60, 300], $policy['backoff']);
        $this->assertFalse($this->registry()->isRegistered('MysteryJob'));
    }

    public function test_invalid_registry_entry_is_rejected(): void
    {
        config()->set('laraslice.queues.registry', [
            ['name' => 'bad.job', 'job' => 'BadJob', 'queue' => 'reports', 'attempts' => 0, 'timeout' => 300, 'backoff' => [30]],
        ]);
        try {
            $this->registry()->policyFor('BadJob');
            $this->fail('expected invalid_policy');
        } catch (QueuesJobsException $e) {
            $this->assertSame('queuesjobs.invalid_policy', $e->errorCode);
            $this->assertSame('validation', $e->category);
            $this->assertSame(422, $e->httpStatus());
        }
    }

    public function test_entry_validity_rules(): void
    {
        $base = ['queue' => 'q', 'attempts' => 1, 'timeout' => 1, 'backoff' => []];
        $this->assertTrue(JobRegistry::isValidEntry($base));
        $this->assertFalse(JobRegistry::isValidEntry(array_merge($base, ['queue' => ''])));
        $this->assertFalse(JobRegistry::isValidEntry(array_merge($base, ['attempts' => 0])));
        $this->assertFalse(JobRegistry::isValidEntry(array_merge($base, ['timeout' => 0])));
        $this->assertFalse(JobRegistry::isValidEntry(array_merge($base, ['backoff' => [-1]])));
        $this->assertFalse(JobRegistry::isValidEntry(array_merge($base, ['backoff' => 'soon'])));
    }
}
