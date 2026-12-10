<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LaraSlice\Slices\Notifications\Jobs\FlushNotificationDigest;
use LaraSlice\Tests\TestCase;

/**
 * Queues/Jobs — Horizon-pattern web surface (UI rebuild S6):
 * tabs, failed-job search and guarded bulk retry.
 */
class QueuesJobsWebTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.queues.enabled', true);
        $app['config']->set('laraslice.notifications.enabled', true);
    }

    private function seedFailed(int $batch = 1, string $queue = 'notifications', string $exception = 'RuntimeException: boom'): int
    {
        $job = new FlushNotificationDigest($batch);
        $payload = json_encode([
            'uuid' => (string) Str::uuid(),
            'displayName' => $job::class,
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'maxTries' => 3,
            'data' => ['commandName' => $job::class, 'command' => serialize($job)],
        ]);

        return (int) DB::table('failed_jobs')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => $queue,
            'payload' => $payload,
            'exception' => $exception,
            'failed_at' => now(),
        ]);
    }

    public function test_tabs_render_and_registry_lives_under_its_tab(): void
    {
        $editor = $this->makeUserWithPermissions(['queues.view', 'queues.edit']);
        $this->seedFailed();

        $this->actingAs($editor)->get('/queues')->assertOk()
            ->assertSee('Overview')->assertSee('Recent failures');
        $this->actingAs($editor)->get('/queues?tab=registry')->assertOk()
            ->assertSee('notifications.digest.flush');
        $this->actingAs($editor)->get('/queues?tab=failed')->assertOk()
            ->assertSee('Search failed jobs')->assertSee('Retry selected', false);
    }

    public function test_failed_search_filters_by_queue_and_error(): void
    {
        $editor = $this->makeUserWithPermissions(['queues.view', 'queues.edit']);
        $this->seedFailed(1, 'notifications', 'RuntimeException: smtp down');
        $this->seedFailed(2, 'reports', 'LogicException: bad maths');

        $this->actingAs($editor)->get('/queues?tab=failed&q=reports')->assertOk()
            ->assertSee('bad maths')->assertDontSee('smtp down');
        $this->actingAs($editor)->get('/queues?tab=failed&q=smtp')->assertOk()
            ->assertSee('smtp down')->assertDontSee('bad maths');
    }

    public function test_bulk_retry_requeues_selected_and_audits_each(): void
    {
        config()->set('queue.default', 'database');
        $editor = $this->makeUserWithPermissions(['queues.view', 'queues.edit']);
        $a = $this->seedFailed(1);
        $b = $this->seedFailed(2);
        $c = $this->seedFailed(3);

        $this->actingAs($editor)->post('/queues/failed/bulk-retry', ['ids' => [$a, $b]])
            ->assertRedirect('/queues?tab=failed')
            ->assertSessionHas('success');
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertSame($c, (int) DB::table('failed_jobs')->value('id'));
        $this->assertSame(2, DB::table('jobs')->count());
        $this->assertSame(2, DB::table('laraslice_audit_logs')
            ->where('action', 'queues.failed_job_retried')->where('actor_id', $editor->id)->count());
    }

    public function test_bulk_retry_forbidden_for_view_only(): void
    {
        $viewer = $this->makeUserWithPermissions(['queues.view']);
        $a = $this->seedFailed(1);

        $this->actingAs($viewer)->post('/queues/failed/bulk-retry', ['ids' => [$a]])->assertForbidden();
        $this->assertSame(1, DB::table('failed_jobs')->count());
    }
}
