<?php

namespace LaraSlice\Slices\QueuesJobs\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\QueuesJobs\Exceptions\QueuesJobsException;

/**
 * The failed-job admin surface over the queue runtime's OWN
 * failed_jobs table (QJ-R4..QJ-R6) — no parallel store.
 *
 * Job name resolution: the payload's displayName, else the
 * command class unserialised from the payload, else the raw
 * payload's class marker. Unregistered job classes are listed
 * flagged registered: false, never hidden (QJ-I2).
 *
 * Retry uses Laravel's own queue:retry semantics (the artisan
 * command, invoked in-process with the failed job's uuid):
 * the payload is re-pushed onto its recorded queue/connection
 * and the failed record is forgotten by the command. Forget is
 * the queue:forget equivalent: the failed record is deleted.
 * Both actions require queues.edit and are audited at the true
 * source with the C1 actor (QJ-I6).
 */
class FailedJobService
{
    public const EXCERPT = 500;

    public function __construct(protected JobRegistry $registry) {}

    public static function isPrivileged(?Authenticatable $actor, string $action = 'edit'): bool
    {
        if ($actor === null) {
            return false;
        }

        return Access::isSuperAdmin($actor)
            || Access::isSuperDev($actor)
            || Access::allows($actor, 'queues.'.$action)
            || Access::allows($actor, 'queues.*');
    }

    /** Resolve the job class recorded in a failed_jobs payload. */
    public static function jobNameFromPayload(string $payload): ?string
    {
        $decoded = json_decode($payload, true);
        if (is_array($decoded)) {
            if (! empty($decoded['displayName']) && is_string($decoded['displayName'])) {
                return $decoded['displayName'];
            }
            $command = $decoded['data']['command'] ?? null;
            if (is_string($command) && $command !== '') {
                $job = @unserialize($command);
                if (is_object($job)) {
                    return $job::class;
                }
                if (preg_match('/^O:\d+:"([^"]+)"/', $command, $m)) {
                    return $m[1];
                }
            }
        }
        if (preg_match('/"commandName"\s*:\s*"([^"]+)"/', $payload, $m)) {
            return stripcslashes($m[1]);
        }

        return null;
    }

    /**
     * Present one failed_jobs row for the admin surface.
     *
     * @param  object  $row  a failed_jobs row
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        $job = self::jobNameFromPayload((string) $row->payload) ?? '(unknown)';

        return [
            'id' => (int) $row->id,
            'uuid' => $row->uuid ?? null,
            'job' => $job,
            'name' => $this->registry->find($job)['name'] ?? null,
            'registered' => $this->registry->isRegistered($job),
            'connection' => $row->connection ?? null,
            'queue' => $row->queue ?? null,
            'payload_excerpt' => mb_substr((string) $row->payload, 0, self::EXCERPT),
            'exception_excerpt' => mb_substr((string) ($row->exception ?? ''), 0, self::EXCERPT),
            'exception' => (string) ($row->exception ?? ''),
            'payload' => (string) $row->payload,
            'failed_at' => $row->failed_at ?? null,
        ];
    }

    /** @return array<int, array<string, mixed>> newest first */
    public function listFailed(): array
    {
        return DB::table('failed_jobs')->orderByDesc('failed_at')->orderByDesc('id')->get()
            ->map(fn (object $row) => $this->present($row))->all();
    }

    /** Find a failed_jobs row by numeric id or uuid. */
    public function findFailed(string|int $key): ?object
    {
        $query = DB::table('failed_jobs');
        $row = is_numeric($key)
            ? $query->where('id', (int) $key)->first()
            : DB::table('failed_jobs')->where('uuid', (string) $key)->first();

        return $row;
    }

    /**
     * Retry a failed job (QJ-R5): requeue via queue:retry
     * semantics and audit. Requires queues.edit.
     */
    public function retry(string|int $key, Authenticatable $actor): array
    {
        if (! self::isPrivileged($actor, 'edit')) {
            throw QueuesJobsException::forbidden('queuesjobs.forbidden', 'That actor may not perform this operation.');
        }
        $row = $this->findFailed($key);
        if ($row === null) {
            throw QueuesJobsException::notFound('queuesjobs.not_found', 'That failed job does not exist.');
        }
        $presented = $this->present($row);
        $lookup = $row->uuid ?? (string) $row->id;

        Artisan::call('queue:retry', ['id' => [$lookup]]);

        if ($this->findFailed($row->id) !== null) {
            // The runtime's retry command did not move the record
            // (e.g. a non-database failer in the host): fall back
            // to the API equivalent — re-push the raw payload on
            // its recorded queue, then forget the failed record.
            app('queue')->connection($row->connection ?: null)
                ->pushRaw((string) $row->payload, (string) $row->queue);
            DB::table('failed_jobs')->where('id', $row->id)->delete();
        }

        AuditLogger::record([
            'slice' => 'queuesjobs',
            'action' => 'queues.failed_job_retried',
            'actor_id' => $actor->id,
            'entity_type' => 'failed_job',
            'entity_id' => (int) $row->id,
            'metadata' => ['job' => $presented['job'], 'queue' => $row->queue, 'registered' => $presented['registered']],
        ]);

        return $presented;
    }

    /**
     * Forget a failed job (QJ-R6): delete the failed record,
     * enqueue nothing, audit. Requires queues.edit.
     */
    public function forget(string|int $key, Authenticatable $actor): array
    {
        if (! self::isPrivileged($actor, 'edit')) {
            throw QueuesJobsException::forbidden('queuesjobs.forbidden', 'That actor may not perform this operation.');
        }
        $row = $this->findFailed($key);
        if ($row === null) {
            throw QueuesJobsException::notFound('queuesjobs.not_found', 'That failed job does not exist.');
        }
        $presented = $this->present($row);

        DB::table('failed_jobs')->where('id', $row->id)->delete();

        AuditLogger::record([
            'slice' => 'queuesjobs',
            'action' => 'queues.failed_job_forgotten',
            'actor_id' => $actor->id,
            'entity_type' => 'failed_job',
            'entity_id' => (int) $row->id,
            'metadata' => ['job' => $presented['job'], 'queue' => $row->queue, 'registered' => $presented['registered']],
        ]);

        return $presented;
    }
}
