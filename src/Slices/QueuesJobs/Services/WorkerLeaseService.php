<?php

declare(strict_types=1);

namespace LaraSlice\Slices\QueuesJobs\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Multi-Server Worker Lease, Heartbeat & Graceful Drain Coordinator (D19 / QueuesJobs).
 *
 * Zero external broker required — uses the shared application database with
 * transactional atomic claim guards so multiple stateless worker nodes never
 * double-claim a job, recover crashed leases past TTL, renew heartbeats,
 * enqueue idempotently by job_key, and honor graceful drain state.
 */
final class WorkerLeaseService
{
    public const TABLE_LEASES = 'laraslice_job_leases';

    public const TABLE_CONTROL = 'laraslice_worker_control';

    /** Idempotent enqueue: duplicate active/pending job_key returns existing row without duplication. */
    public static function enqueue(string $jobKey, string $jobClass, array $payload = [], string $queue = 'default', int $maxAttempts = 3): array
    {
        if (! Schema::hasTable(self::TABLE_LEASES)) {
            throw new \RuntimeException('Missing table '.self::TABLE_LEASES.' — run migrations.');
        }

        return DB::transaction(function () use ($jobKey, $jobClass, $payload, $queue, $maxAttempts): array {
            $existing = DB::table(self::TABLE_LEASES)->where('job_key', $jobKey)->first();
            if ($existing) {
                return ['deduplicated' => true, 'id' => (int) $existing->id, 'job_key' => $jobKey, 'status' => $existing->status];
            }

            $now = now();
            $id = DB::table(self::TABLE_LEASES)->insertGetId([
                'job_key' => $jobKey,
                'job_class' => $jobClass,
                'queue' => $queue,
                'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'status' => 'queued',
                'attempts' => 0,
                'max_attempts' => max(1, $maxAttempts),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['deduplicated' => false, 'id' => (int) $id, 'job_key' => $jobKey, 'status' => 'queued'];
        });
    }

    /** Atomically claim the next available or expired-lease job on behalf of a worker node. */
    public static function claimNext(string $workerId, string $queue = 'default', int $ttlSeconds = 60): ?array
    {
        if (self::isDraining($workerId) || self::isDraining('cluster')) {
            return null;
        }
        if (! Schema::hasTable(self::TABLE_LEASES)) {
            return null;
        }

        return DB::transaction(function () use ($workerId, $queue, $ttlSeconds): ?array {
            $now = now();
            $expires = $now->copy()->addSeconds(max(5, $ttlSeconds));
            $token = (string) Str::uuid();

            $candidate = DB::table(self::TABLE_LEASES)
                ->where('queue', $queue)
                ->where(function ($q) use ($now) {
                    $q->where('status', 'queued')
                        ->orWhere(function ($q2) use ($now) {
                            $q2->where('status', 'leased')->where('lease_expires_at', '<=', $now);
                        });
                })
                ->orderBy('id')
                ->first();

            if (! $candidate) {
                return null;
            }

            $updated = DB::table(self::TABLE_LEASES)
                ->where('id', $candidate->id)
                ->where(function ($q) use ($now) {
                    $q->where('status', 'queued')
                        ->orWhere(function ($q2) use ($now) {
                            $q2->where('status', 'leased')->where('lease_expires_at', '<=', $now);
                        });
                })
                ->update([
                    'status' => 'leased',
                    'lease_owner' => $workerId,
                    'lease_token' => $token,
                    'lease_expires_at' => $expires,
                    'heartbeat_at' => $now,
                    'attempts' => ((int) $candidate->attempts) + 1,
                    'updated_at' => $now,
                ]);

            if ($updated !== 1) {
                return null;
            }

            return [
                'id' => (int) $candidate->id,
                'job_key' => $candidate->job_key,
                'job_class' => $candidate->job_class,
                'queue' => $candidate->queue,
                'payload' => json_decode((string) $candidate->payload, true) ?: [],
                'lease_token' => $token,
                'lease_owner' => $workerId,
                'attempts' => ((int) $candidate->attempts) + 1,
            ];
        });
    }

    public static function heartbeat(string $leaseToken, string $workerId, int $extendSeconds = 60): bool
    {
        $now = now();

        return DB::table(self::TABLE_LEASES)
            ->where('lease_token', $leaseToken)
            ->where('lease_owner', $workerId)
            ->where('status', 'leased')
            ->update([
                'heartbeat_at' => $now,
                'lease_expires_at' => $now->copy()->addSeconds(max(5, $extendSeconds)),
                'updated_at' => $now,
            ]) === 1;
    }

    public static function complete(string $leaseToken, string $workerId): bool
    {
        $now = now();

        return DB::table(self::TABLE_LEASES)
            ->where('lease_token', $leaseToken)
            ->where('lease_owner', $workerId)
            ->where('status', 'leased')
            ->update([
                'status' => 'completed',
                'completed_at' => $now,
                'updated_at' => $now,
            ]) === 1;
    }

    public static function fail(string $leaseToken, string $workerId, string $error): bool
    {
        $now = now();

        return DB::table(self::TABLE_LEASES)
            ->where('lease_token', $leaseToken)
            ->where('lease_owner', $workerId)
            ->where('status', 'leased')
            ->update([
                'status' => 'failed',
                'last_error' => mb_substr($error, 0, 1000),
                'updated_at' => $now,
            ]) === 1;
    }

    public static function requestDrain(string $workerId = 'cluster', ?string $actor = null): void
    {
        if (! Schema::hasTable(self::TABLE_CONTROL)) {
            return;
        }
        DB::table(self::TABLE_CONTROL)->updateOrInsert(
            ['worker_name' => $workerId],
            ['drain_requested' => true, 'updated_by' => $actor, 'updated_at' => now()]
        );
    }

    public static function resume(string $workerId = 'cluster', ?string $actor = null): void
    {
        if (! Schema::hasTable(self::TABLE_CONTROL)) {
            return;
        }
        DB::table(self::TABLE_CONTROL)->updateOrInsert(
            ['worker_name' => $workerId],
            ['drain_requested' => false, 'updated_by' => $actor, 'updated_at' => now()]
        );
    }

    public static function isDraining(string $workerId = 'cluster'): bool
    {
        if (! Schema::hasTable(self::TABLE_CONTROL)) {
            return false;
        }

        return (bool) DB::table(self::TABLE_CONTROL)
            ->where('worker_name', $workerId)
            ->value('drain_requested');
    }
}
