<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use LaraSlice\Slices\Notifications\Contracts\JobDispatcherInterface;
use LaraSlice\Slices\Notifications\Jobs\FlushNotificationDigest;
use LaraSlice\Slices\Notifications\Models\Notification;
use LaraSlice\Slices\Notifications\Models\NotificationDigestBatch;
use LaraSlice\Slices\Notifications\Services\NotificationDigestService;
use LaraSlice\Slices\Notifications\Services\NotificationDispatchService;
use LaraSlice\Slices\Notifications\Services\NotificationPreferenceService;
use LaraSlice\Slices\QueuesJobs\Exceptions\QueuesJobsException;
use LaraSlice\Slices\QueuesJobs\Services\FailedJobService;
use LaraSlice\Slices\QueuesJobs\Services\QueueHealthService;
use LaraSlice\Slices\QueuesJobs\Services\QueueJobDispatcher;
use LaraSlice\Tests\TestCase;

/** A corpus job declaring the standard policy properties. */
class QjSampleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries;

    public $timeout;

    public $backoff;

    public static int $handled = 0;

    public function handle(): void
    {
        self::$handled++;
    }
}

/**
 * Framework Queues/Jobs slice (SliceContract declaration
 * 0.1.0), gate ON. Governance over Laravel's own jobs /
 * failed_jobs tables (sqlite in tests); no parallel store.
 */
class QueuesJobsSliceTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.queues.enabled', true);
        $app['config']->set('laraslice.notifications.enabled', true);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        QjSampleJob::$handled = 0;
    }

    private function seedFailed(object $job, string $queue = 'notifications', string $exception = 'RuntimeException: boom'): int
    {
        $payload = json_encode([
            'uuid' => (string) Str::uuid(),
            'displayName' => $job::class,
            'job' => 'Illuminate\Queue\CallQueuedHandler@call',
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

    public function test_gate_on_registers_the_slice_routes(): void
    {
        $this->assertTrue(Route::has('queues.index'));
        $this->assertTrue(Route::has('queues.failed.retry'));
        $this->assertTrue(Route::has('api.queues.health'));
        $this->assertTrue(Route::has('api.queues.failed.index'));
        $this->assertTrue(Route::has('api.queues.failed.forget'));
    }

    public function test_port_is_rebound_to_the_queue_dispatcher_when_gate_on(): void
    {
        $this->assertInstanceOf(QueueJobDispatcher::class, app(JobDispatcherInterface::class));
    }

    public function test_dispatcher_applies_registry_policy_with_queue_fake(): void
    {
        config()->set('laraslice.queues.registry', array_merge(
            (array) config('laraslice.queues.registry'),
            [['name' => 'test.sample', 'job' => QjSampleJob::class, 'queue' => 'reports', 'attempts' => 2, 'timeout' => 300, 'backoff' => [30]]]
        ));
        Queue::fake();

        app(QueueJobDispatcher::class)->dispatch(new QjSampleJob);
        app(QueueJobDispatcher::class)->dispatch(new FlushNotificationDigest(1));

        Queue::assertPushedOn('reports', QjSampleJob::class);
        Queue::assertPushedOn('notifications', FlushNotificationDigest::class);
        Queue::assertPushed(QjSampleJob::class, function (QjSampleJob $job) {
            return $job->tries === 2 && $job->timeout === 300 && $job->backoff === [30];
        });
    }

    public function test_dispatcher_database_driver_pushes_job_with_policy(): void
    {
        config()->set('queue.default', 'database');
        config()->set('laraslice.queues.registry', array_merge(
            (array) config('laraslice.queues.registry'),
            [['name' => 'test.sample', 'job' => QjSampleJob::class, 'queue' => 'reports', 'attempts' => 2, 'timeout' => 300, 'backoff' => [30]]]
        ));

        app(QueueJobDispatcher::class)->dispatch(new QjSampleJob);

        $row = DB::table('jobs')->first();
        $this->assertNotNull($row);
        $this->assertSame('reports', $row->queue);
        $this->assertStringContainsString(QjSampleJob::class, str_replace('\\\\', '\\', (string) $row->payload));
        $payload = json_decode((string) $row->payload, true);
        $command = $payload['data']['command'] ?? '';
        $this->assertStringContainsString('tries', $command);
        $this->assertSame(0, QjSampleJob::$handled);
    }

    public function test_nt_digest_flush_runs_unchanged_through_the_qj_dispatcher(): void
    {
        $user = $this->makeUser();
        app(NotificationPreferenceService::class)->set($user, 'welcome', 'mail', ['delivery' => 'digest'], $user);
        app(NotificationDispatchService::class)->notify($user, 'welcome', ['name' => 'Ada']);
        $this->assertSame(1, Notification::where('status', 'digest_pending')->count());
        $this->assertSame(0, NotificationDigestBatch::count());

        // The NT port now resolves to the QJ dispatcher; with the
        // sync queue connection the queued flush executes and the
        // NT semantics are exactly NT-R6.
        app(NotificationDigestService::class)->queueFlush($user->id);

        $this->assertSame(1, NotificationDigestBatch::count());
        $this->assertSame(0, Notification::where('status', 'digest_pending')->count());
        $this->assertSame(1, Notification::where('status', 'sent')->whereNotNull('digest_batch_id')->count());
    }

    public function test_failed_list_resolves_names_and_flags_unregistered(): void
    {
        $this->seedFailed(new FlushNotificationDigest(1));
        $this->seedFailed(new QjSampleJob, 'default', 'Error: gone');

        $list = app(FailedJobService::class)->listFailed();
        $this->assertCount(2, $list);
        $byJob = collect($list)->keyBy('job');
        $nt = $byJob[FlushNotificationDigest::class];
        $this->assertTrue($nt['registered']);
        $this->assertSame('notifications.digest.flush', $nt['name']);
        $this->assertSame('notifications', $nt['queue']);
        $this->assertStringContainsString('RuntimeException: boom', $nt['exception_excerpt']);
        $sample = $byJob[QjSampleJob::class];
        $this->assertFalse($sample['registered']);
        $this->assertNull($sample['name']);
    }

    public function test_retry_requeues_failed_job_and_audits(): void
    {
        config()->set('queue.default', 'database');
        $editor = $this->makeUserWithPermissions(['queues.edit']);
        $id = $this->seedFailed(new FlushNotificationDigest(1));

        $presented = app(FailedJobService::class)->retry($id, $editor);

        $this->assertSame(FlushNotificationDigest::class, $presented['job']);
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $job = DB::table('jobs')->first();
        $this->assertNotNull($job);
        $this->assertSame('notifications', $job->queue);
        $this->assertTrue(DB::table('laraslice_audit_logs')
            ->where('action', 'queues.failed_job_retried')->where('actor_id', $editor->id)->exists());
    }

    public function test_retry_unknown_failed_job_is_not_found(): void
    {
        $editor = $this->makeUserWithPermissions(['queues.edit']);
        try {
            app(FailedJobService::class)->retry(999, $editor);
            $this->fail('expected not_found');
        } catch (QueuesJobsException $e) {
            $this->assertSame('queuesjobs.not_found', $e->errorCode);
            $this->assertSame(404, $e->httpStatus());
        }
    }

    public function test_forget_removes_failed_job_and_audits(): void
    {
        $editor = $this->makeUserWithPermissions(['queues.edit']);
        $id = $this->seedFailed(new FlushNotificationDigest(1));

        app(FailedJobService::class)->forget($id, $editor);

        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertTrue(DB::table('laraslice_audit_logs')
            ->where('action', 'queues.failed_job_forgotten')->where('actor_id', $editor->id)->exists());
    }

    public function test_health_summary_counts_are_exact(): void
    {
        $now = time();
        foreach ([['webhooks', 600], ['webhooks', 60], ['reports', 120]] as [$queue, $age]) {
            DB::table('jobs')->insert([
                'queue' => $queue, 'payload' => '{}', 'attempts' => 0,
                'available_at' => $now, 'created_at' => $now - $age,
            ]);
        }
        $this->seedFailed(new FlushNotificationDigest(1));

        $summary = app(QueueHealthService::class)->summary($now);
        $this->assertSame(['reports' => 1, 'webhooks' => 2], $summary['queues']);
        $this->assertSame(3, $summary['pending_total']);
        $this->assertSame(1, $summary['failed_total']);
        $this->assertSame(600, $summary['oldest_pending_age_seconds']);
    }

    public function test_health_summary_empty_queue(): void
    {
        $summary = app(QueueHealthService::class)->summary(time());
        $this->assertSame([], $summary['queues']);
        $this->assertSame(0, $summary['pending_total']);
        $this->assertNull($summary['oldest_pending_age_seconds']);
    }

    public function test_admin_ui_shows_health_registry_and_failed_jobs(): void
    {
        $editor = $this->makeUserWithPermissions(['queues.view', 'queues.edit']);
        $this->seedFailed(new FlushNotificationDigest(1));

        $this->actingAs($editor)->get('/queues')->assertOk()
            ->assertSee('Queues')
            ->assertSee('notifications.digest.flush')
            ->assertSee(FlushNotificationDigest::class)
            ->assertSee('Retry');
    }

    public function test_api_health_and_failed_list_for_viewer(): void
    {
        $viewer = $this->makeUserWithPermissions(['queues.view']);
        $this->seedFailed(new FlushNotificationDigest(1));

        $this->actingAs($viewer, 'sanctum')->getJson('/api/queues/health')->assertOk()
            ->assertJsonPath('data.failed_total', 1)
            ->assertJsonPath('data.pending_total', 0);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/queues/failed')->assertOk()
            ->assertJsonPath('data.0.job', FlushNotificationDigest::class)
            ->assertJsonPath('data.0.registered', true);
    }

    public function test_view_only_actor_gets_403_on_retry_and_forget_with_state_unchanged(): void
    {
        $viewer = $this->makeUserWithPermissions(['queues.view']);
        $id = $this->seedFailed(new FlushNotificationDigest(1));

        $this->actingAs($viewer, 'sanctum')->postJson("/api/queues/failed/{$id}/retry")->assertForbidden();
        $this->actingAs($viewer, 'sanctum')->deleteJson("/api/queues/failed/{$id}")->assertForbidden();
        $this->actingAs($viewer)->post("/queues/failed/{$id}/retry")->assertForbidden();
        $this->actingAs($viewer)->post("/queues/failed/{$id}/forget")->assertForbidden();

        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_editor_retry_and_forget_via_api(): void
    {
        config()->set('queue.default', 'database');
        $editor = $this->makeUserWithPermissions(['queues.view', 'queues.edit']);
        $id = $this->seedFailed(new FlushNotificationDigest(1));

        $this->actingAs($editor, 'sanctum')->postJson("/api/queues/failed/{$id}/retry")->assertOk()
            ->assertJsonPath('data.job', FlushNotificationDigest::class);
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, DB::table('jobs')->count());

        $id2 = $this->seedFailed(new FlushNotificationDigest(2));
        $this->actingAs($editor, 'sanctum')->deleteJson("/api/queues/failed/{$id2}")->assertOk();
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }
}
