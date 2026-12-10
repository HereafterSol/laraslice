<?php

declare(strict_types=1);

namespace LaraSlice\Slices\QueuesJobs\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Transactional Outbox over the Application DB (D19 / Adopt ServiceStack pattern).
 *
 * Records domain dispatch intents atomically inside the caller's DB transaction
 * with optional idempotency_key deduplication, then relays them to
 * WorkerLeaseService without an external message broker.
 */
final class DatabaseOutboxService
{
    public const TABLE = 'laraslice_job_outbox';

    /** @return array{deduplicated: bool, id: int, status: string} */
    public static function record(
        string $eventType,
        string $jobClass,
        array $payload,
        ?string $idempotencyKey = null,
        string $queue = 'default',
        ?string $aggregateType = null,
        ?string $aggregateId = null,
    ): array {
        if (! Schema::hasTable(self::TABLE)) {
            throw new \RuntimeException('Missing table '.self::TABLE.' — run migrations.');
        }

        return DB::transaction(function () use ($eventType, $jobClass, $payload, $idempotencyKey, $queue, $aggregateType, $aggregateId): array {
            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $existing = DB::table(self::TABLE)->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return ['deduplicated' => true, 'id' => (int) $existing->id, 'status' => $existing->status];
                }
            }

            $now = now();
            $id = DB::table(self::TABLE)->insertGetId([
                'idempotency_key' => $idempotencyKey ?: null,
                'aggregate_type' => $aggregateType,
                'aggregate_id' => $aggregateId,
                'event_type' => $eventType,
                'job_class' => $jobClass,
                'queue' => $queue,
                'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'attempts' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['deduplicated' => false, 'id' => (int) $id, 'status' => 'pending'];
        });
    }

    /** Relay up to $limit pending outbox rows idempotently into WorkerLeaseService. */
    public static function relayBatch(int $limit = 50): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return ['relayed' => 0, 'failed' => 0];
        }

        $relayed = 0;
        $failed = 0;
        $rows = DB::table(self::TABLE)->where('status', 'pending')->orderBy('id')->limit($limit)->get();

        foreach ($rows as $row) {
            DB::transaction(function () use ($row, &$relayed, &$failed): void {
                $claimed = DB::table(self::TABLE)
                    ->where('id', $row->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'relaying', 'attempts' => ((int) $row->attempts) + 1, 'updated_at' => now()]);
                if ($claimed !== 1) {
                    return;
                }

                try {
                    $payload = json_decode((string) $row->payload, true) ?: [];
                    $jobKey = $row->idempotency_key ?: ('outbox:'.$row->id);
                    WorkerLeaseService::enqueue($jobKey, (string) $row->job_class, $payload, (string) $row->queue);

                    DB::table(self::TABLE)->where('id', $row->id)->update([
                        'status' => 'dispatched',
                        'dispatched_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $relayed++;
                } catch (\Throwable $e) {
                    DB::table(self::TABLE)->where('id', $row->id)->update([
                        'status' => 'failed',
                        'last_error' => mb_substr($e->getMessage(), 0, 1000),
                        'updated_at' => now(),
                    ]);
                    $failed++;
                }
            });
        }

        return ['relayed' => $relayed, 'failed' => $failed];
    }
}
